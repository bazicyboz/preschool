<?php

namespace Tests;

use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Auth\JwtService;
use App\Support\Tenancy\TenantContext;
use Closure;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Permissions and system roles exist in every test database. */
    protected bool $seed = true;

    protected string $seeder = PermissionSeeder::class;

    /**
     * Every request starts like a fresh PHP-FPM request: no cached guard
     * user and no tenant context left over from earlier calls. The context is
     * cleared again afterwards so test code cannot lean on it by accident.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        try {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        } finally {
            $this->app['auth']->forgetGuards();
            $this->app->forgetScopedInstances();
        }
    }

    /** @return array{0: Tenant, 1: School} */
    public function tenantWithSchool(): array
    {
        $tenant = Tenant::factory()->create();
        $school = School::factory()->create(['tenant_id' => $tenant->id]);

        return [$tenant, $school];
    }

    public function userWithRole(Tenant $tenant, string $roleKey, ?string $schoolId = null, array $attributes = []): User
    {
        return User::factory()->withRole($roleKey, $schoolId)->create(['tenant_id' => $tenant->id] + $attributes);
    }

    /**
     * Authenticate the following requests as this user with a real JWT.
     * The token stays on the test case until the next call, so switch users
     * by calling this again rather than reusing an earlier return value.
     */
    public function actingAsUser(User $user): static
    {
        $token = $this->app->make(JwtService::class)->issue($user, $user->allowedSchoolIds())['access_token'];

        return $this->withToken($token)->withHeader('Accept', 'application/json');
    }

    /** Run assertions or setup code inside a tenant. */
    public function inTenant(Tenant|string $tenant, Closure $callback): mixed
    {
        return $this->app->make(TenantContext::class)->run($tenant instanceof Tenant ? $tenant->id : $tenant, $callback);
    }
}
