<?php

namespace App\Modules\Platform\Console;

use App\Modules\Auth\Services\AuthLinkService;
use App\Modules\Iam\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * For the server owner over SSH: prints a one-time link to set a new
 * password, for when email is not set up. Run with no email to see each
 * school group's sign-in code and its School Admin emails.
 */
class ResetLink extends Command
{
    protected $signature = 'preschool:reset-link
        {email? : The login email to make a link for}
        {--tenant= : The school group\'s sign-in code, if the email is used in more than one}';

    protected $description = 'Print a one-time set-password link for a login (or list school groups and their admins)';

    public function handle(AuthLinkService $links, TenantContext $context): int
    {
        $email = $this->argument('email');
        if (! $email) {
            $rows = DB::table('tenants')->leftJoin('users', 'users.tenant_id', '=', 'tenants.id')
                ->leftJoin('user_roles', 'user_roles.user_id', '=', 'users.id')
                ->leftJoin('roles', 'roles.id', '=', 'user_roles.role_id')
                ->where(fn ($q) => $q->where('roles.key', 'school_admin')->orWhereNull('roles.key'))
                ->whereNull('users.deleted_at')
                ->orderBy('tenants.slug')->orderBy('users.email')
                ->get(['tenants.slug', 'tenants.name', 'users.email', 'users.status'])
                ->map(fn ($r) => [$r->slug, $r->name, $r->email ?? '-', $r->status ?? '-'])->unique()->values()->all();
            $this->table(['Sign-in code', 'School group', 'School Admin email', 'Status'], $rows);
            $this->line('Run again with an email: php artisan preschool:reset-link someone@example.com');

            return self::SUCCESS;
        }

        $users = $context->withoutTenancy(fn () => User::query()->where('email', $email)
            ->when($this->option('tenant'), fn ($q, $slug) => $q->whereIn('tenant_id', DB::table('tenants')->where('slug', $slug)->select('id')))
            ->get());

        if ($users->isEmpty()) {
            $this->error('No login has that email'.($this->option('tenant') ? ' in that school group.' : '.'));

            return self::FAILURE;
        }
        if ($users->count() > 1) {
            $this->error('That email is used in more than one school group. Add --tenant= with one of: '.DB::table('tenants')->whereIn('id', $users->pluck('tenant_id'))->pluck('slug')->implode(', '));

            return self::FAILURE;
        }

        $user = $users->first();
        if (in_array($user->status, ['SUSPENDED', 'DISABLED'], true)) {
            $this->error('This login is '.strtolower($user->status).'. Turn it back on before setting a password.');

            return self::FAILURE;
        }

        [$type, $path] = $user->status === 'INVITED' ? ['INVITE', 'accept-invite'] : ['PASSWORD_RESET', 'reset-password'];
        $url = $context->run($user->tenant_id, fn () => $links->url($path, $links->create($user, $type)));
        $slug = DB::table('tenants')->where('id', $user->tenant_id)->value('slug');

        $this->info("Set-password link for {$user->email} (school group sign-in code: {$slug}).");
        $this->line('It works once and expires in '.config('preschool.auth.link_ttl_minutes').' minutes:');
        $this->line($url);

        return self::SUCCESS;
    }
}
