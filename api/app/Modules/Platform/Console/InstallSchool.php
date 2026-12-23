<?php

namespace App\Modules\Platform\Console;

use App\Modules\Auth\Notifications\AuthLinkNotification;
use App\Modules\Auth\Services\AuthLinkService;
use App\Modules\Iam\Models\Role;
use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * First-time setup on a real server: permissions, the school group, its
 * first branch and a School Admin login. The admin sets their own password
 * from the invite link this prints (and emails, when mail is set up).
 */
class InstallSchool extends Command
{
    protected $signature = 'preschool:install
        {--group= : School group name, e.g. "Little Stars Nursery Group"}
        {--slug= : Short sign-in code for the group, e.g. little-stars}
        {--branch= : First branch name, e.g. "Little Stars Nursery, JLT"}
        {--code= : Branch code, e.g. JLT}
        {--emirate=DXB : AUH, DXB, SHJ, AJM, UAQ, RAK or FUJ}
        {--admin-email= : Email of the School Admin}
        {--admin-name= : First name of the School Admin}';

    protected $description = 'Create the school group, first branch and School Admin login on a new server';

    public function handle(AuthLinkService $links): int
    {
        $this->call('db:seed', ['--class' => PermissionSeeder::class, '--force' => true]);

        $group = $this->option('group') ?: $this->ask('School group name');
        $slug = $this->option('slug') ?: $this->ask('Short sign-in code for the group (letters, numbers, dashes)');
        $branch = $this->option('branch') ?: $this->ask('First branch name');
        $code = $this->option('code') ?: $this->ask('Branch code (e.g. JLT)');
        $email = $this->option('admin-email') ?: $this->ask('School Admin email');
        $name = $this->option('admin-name') ?: $this->ask('School Admin first name');

        if (! preg_match('/^[a-z0-9-]{2,50}$/', (string) $slug) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Use lower-case letters, numbers and dashes for the code, and a valid email.');

            return self::FAILURE;
        }
        if (Tenant::query()->where('slug', $slug)->exists()) {
            $this->error("A school group with the code \"$slug\" already exists.");

            return self::FAILURE;
        }

        $tenant = Tenant::query()->create(['name' => $group, 'slug' => $slug, 'status' => 'ACTIVE']);
        $user = TenantContext::current()->run($tenant->id, function () use ($branch, $code, $email, $name) {
            return DB::transaction(function () use ($branch, $code, $email, $name) {
                School::query()->create(['name_en' => $branch, 'code' => strtoupper((string) $code), 'emirate' => strtoupper((string) $this->option('emirate'))]);
                $user = User::query()->create(['email' => $email, 'first_name' => $name, 'status' => 'INVITED', 'preferred_locale' => 'en']);
                $role = Role::query()->whereNull('tenant_id')->where('key', 'school_admin')->firstOrFail();
                $user->roleAssignments()->create(['role_id' => $role->id, 'school_id' => null]);

                return $user;
            });
        });

        $url = TenantContext::current()->run($tenant->id, fn () => $links->url('accept-invite', $links->create($user, 'INVITE')));
        try {
            $user->notify(new AuthLinkNotification('invite', $url));
        } catch (\Throwable) {
            $this->warn('The invite email could not be sent. Use the link below.');
        }

        $this->info("Created \"$group\" (sign-in code: $slug) with the branch \"$branch\".");
        $this->line('Open this link once to set the School Admin password (it expires, and works one time only):');
        $this->line($url);

        return self::SUCCESS;
    }
}
