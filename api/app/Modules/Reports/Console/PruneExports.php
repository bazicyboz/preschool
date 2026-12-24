<?php

namespace App\Modules\Reports\Console;

use App\Modules\Documents\Models\ExportJob;
use App\Modules\Reports\ReportService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneExports extends Command
{
    protected $signature = 'reports:prune-exports';

    protected $description = 'Delete export files past their expiry date';

    public function handle(TenantContext $context): int
    {
        $count = 0;
        $context->withoutTenancy(function () use (&$count) {
            ExportJob::query()->where('status', 'DONE')->where('expires_at', '<', now())->each(function (ExportJob $job) use (&$count) {
                if ($job->storage_key) {
                    Storage::disk(ReportService::disk())->delete($job->storage_key);
                }
                $job->forceFill(['status' => 'EXPIRED', 'storage_key' => null])->save();
                $count++;
            });
        });
        $this->info("Removed $count expired export(s).");

        return self::SUCCESS;
    }
}
