<?php

namespace App\Modules\Reports;

use App\Modules\Documents\Models\ExportJob;
use App\Modules\Iam\Models\User;
use App\Modules\Reports\Exports\ExportWriter;
use App\Modules\Reports\Reports\Report;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Storage;

class ReportService
{
    public function __construct(private ExportWriter $writer) {}

    /** @param class-string<Report> $class */
    public function make(string $class, User $user, ?array $schoolIds, array $filters): Report
    {
        return (new $class)->prepare($user, $schoolIds, $filters);
    }

    /** Builds the file for an export job, stores it and marks the job done or failed. */
    public function run(ExportJob $job, User $user): void
    {
        $class = ReportRegistry::find($job->report);
        $filters = $job->filters ?? [];
        $locale = $filters['_locale'] ?? 'en';
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $job->forceFill(['status' => 'RUNNING'])->save();
            $report = $this->make($class, $user, $filters['_schools'] ?? null, $filters);
            $rows = $report->rows();
            $content = $this->writer->write($report, $rows, $job->format, $locale, ['subtitle' => self::subtitle($report, $locale)]);
            $key = "exports/{$job->tenant_id}/{$job->id}.{$job->format}";
            Storage::disk(self::disk())->put($key, $content);
            $job->forceFill([
                'status' => 'DONE', 'storage_key' => $key, 'row_count' => count($rows),
                'expires_at' => now()->addDays((int) config('preschool.exports.keep_days', 7)), 'error' => null,
            ])->save();
            AuditLogger::write('EXPORT', 'Report', $job->id, $job->tenant_id, after: ['report' => $job->report, 'format' => $job->format, 'rows' => count($rows)], actorId: $user->id);
        } catch (\Throwable $e) {
            report($e);
            $job->forceFill(['status' => 'FAILED', 'error' => 'The export could not be created.'])->save();
        } finally {
            app()->setLocale($previous);
        }
    }

    public static function subtitle(Report $report, string $locale): string
    {
        $today = now('Asia/Dubai')->toDateString();
        if ($report::usesPeriod()) {
            return $locale === 'ar' ? "الفترة: {$report->from} إلى {$report->to}" : "Period: {$report->from} to {$report->to}";
        }

        return $locale === 'ar' ? "كما في {$today}" : "As of {$today}";
    }

    public static function disk(): string
    {
        return (string) config('filesystems.documents_disk', 'local');
    }
}
