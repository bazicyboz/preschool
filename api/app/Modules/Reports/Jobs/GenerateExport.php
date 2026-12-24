<?php

namespace App\Modules\Reports\Jobs;

use App\Modules\Documents\Models\ExportJob;
use App\Modules\Iam\Models\User;
use App\Modules\Reports\ReportService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Builds a large export in the background (the cron-driven queue on shared hosting). */
class GenerateExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public string $tenantId, public string $exportJobId) {}

    public function handle(ReportService $service, TenantContext $context): void
    {
        $context->run($this->tenantId, function () use ($service, $context) {
            $job = ExportJob::query()->find($this->exportJobId);
            $user = $job ? User::query()->find($job->requested_by_id) : null;
            if (! $job || ! $user || $job->status !== 'QUEUED') {
                return;
            }
            $context->run($this->tenantId, fn () => $service->run($job, $user), $user);
        });
    }
}
