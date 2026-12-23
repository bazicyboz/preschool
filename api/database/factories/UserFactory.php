<?php

namespace Database\Factories;

use App\Modules\Iam\Models\Role;
use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public const PASSWORD = 'Correct-horse-42';

    public function definition(): array
    {
        static $hash;

        return [
            'tenant_id' => Tenant::factory(),
            'email' => fake()->unique()->safeEmail(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'password_hash' => $hash ??= Hash::make(self::PASSWORD),
            'status' => 'ACTIVE',
            'preferred_locale' => 'en',
        ];
    }

    public function invited(): static
    {
        return $this->state(['status' => 'INVITED', 'password_hash' => null]);
    }

    /** Assign a system role, optionally limited to one school. */
    public function withRole(string $roleKey, ?string $schoolId = null): static
    {
        return $this->afterCreating(function (User $user) use ($roleKey, $schoolId) {
            app(TenantContext::class)->withoutTenancy(function () use ($user, $roleKey, $schoolId) {
                $role = Role::query()->whereNull('tenant_id')->where('key', $roleKey)->firstOrFail();
                $user->roleAssignments()->forceCreate([
                    'tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'role_id' => $role->id, 'school_id' => $schoolId,
                ]);
            });
        });
    }
}
