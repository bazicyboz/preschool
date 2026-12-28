<?php

namespace App\Modules\Daycare\Console;

use App\Modules\Daycare\Services\DaycareService;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** On the 1st: this month's daycare invoices for every tenant. Safe to run twice. */
class BillDaycareMonth extends Command
{
    protected $signature = 'daycare:bill-month {period? : YYYY-MM, this month if left out}';

    protected $description = 'Issue the monthly daycare invoices';

    public function handle(DaycareService $daycare): int
    {
        $period = $this->argument('period') ?? now(DaycareService::TZ)->format('Y-m');
        foreach (Tenant::query()->pluck('id') as $tenantId) {
            $result = TenantContext::current()->run($tenantId, fn () => $daycare->billMonth($period));
            $this->line("{$tenantId}: {$result['created']} invoices, AED {$result['total']}");
        }

        return self::SUCCESS;
    }
}
