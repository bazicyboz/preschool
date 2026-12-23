<?php

namespace App\Modules\Finance\Console;

use App\Modules\Finance\Models\Invoice;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Daily: issued invoices past their due date become OVERDUE. */
class MarkOverdueInvoices extends Command
{
    protected $signature = 'finance:mark-overdue';

    protected $description = 'Mark issued invoices past their due date as overdue';

    public function handle(): int
    {
        $count = TenantContext::current()->withoutTenancy(fn () => Invoice::query()
            ->where('status', 'ISSUED')->where('due_date', '<', now('Asia/Dubai')->toDateString())
            ->update(['status' => 'OVERDUE', 'updated_at' => now()->format('Y-m-d H:i:s.v')]));

        $this->info("$count invoice(s) marked overdue.");

        return self::SUCCESS;
    }
}
