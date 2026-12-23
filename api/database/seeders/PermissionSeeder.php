<?php

namespace Database\Seeders;

use App\Modules\Iam\Models\Permission;
use App\Modules\Iam\Models\Role;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Syncs config/permissions.php into the permissions table and the nine
 * system role templates. Safe to run on every deploy.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(TenantContext::class)->withoutTenancy(function () {
            $config = config('permissions');
            $keys = [];

            foreach ($config['permissions'] as $module => $resources) {
                foreach ($resources as $resource => $actions) {
                    foreach ($actions as $action) {
                        $key = "$module.$resource.$action";
                        $keys[] = $key;
                        Permission::query()->updateOrCreate(['key' => $key], [
                            'module' => $module,
                            'description' => Str::headline($action).' '.str_replace('_', ' ', $resource),
                            'is_sensitive' => self::matchesAny($key, $config['sensitive']),
                        ]);
                    }
                }
            }

            Permission::query()->whereNotIn('key', $keys)->delete();
            $allPermissions = Permission::query()->pluck('id', 'key');

            foreach ($config['roles'] as $roleKey => $role) {
                $model = Role::query()->whereNull('tenant_id')->where('key', $roleKey)->first()
                    ?? new Role(['key' => $roleKey]);
                $model->fill([
                    'name_en' => $role['name_en'],
                    'name_ar' => $role['name_ar'],
                    'description' => $role['description'],
                    'is_system' => true,
                ])->save();

                $grant = $allPermissions->filter(fn ($id, $key) => self::matchesAny($key, $role['permissions']));
                $model->permissions()->sync($grant->values()->all());
            }
        });
    }

    public static function matchesAny(string $key, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (Str::is($pattern, $key)) {
                return true;
            }
        }

        return false;
    }
}
