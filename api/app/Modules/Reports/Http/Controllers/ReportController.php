<?php

namespace App\Modules\Reports\Http\Controllers;

use App\Modules\Documents\Models\ExportJob;
use App\Modules\Reports\Exports\ExportWriter;
use App\Modules\Reports\Jobs\GenerateExport;
use App\Modules\Reports\ReportRegistry;
use App\Modules\Reports\Reports\Report;
use App\Modules\Reports\ReportService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ReportController
{
    /** Rows shown on screen; exports carry every row. */
    private const SCREEN_LIMIT = 500;

    public function __construct(private ReportService $service) {}

    /** GET /reports: the reports this user may run. */
    public function index(Request $request): JsonResponse
    {
        $locale = app()->getLocale();

        return response()->json(['data' => array_map(fn ($class) => [
            'key' => $class::key(),
            'title' => $class::title()[$locale] ?? $class::title()['en'],
            'uses_period' => $class::usesPeriod(),
            'filters' => array_keys($class::rules()),
        ], ReportRegistry::forUser($request->user()))]);
    }

    /** GET /reports/{key}?from=&to=&school_id= */
    public function show(Request $request, string $key): JsonResponse
    {
        [$report] = $this->report($request, $key);
        $rows = $report->rows();
        $locale = app()->getLocale();

        return response()->json(['data' => [
            'key' => $report::key(),
            'title' => $report::title()[$locale] ?? $report::title()['en'],
            'subtitle' => ReportService::subtitle($report, $locale),
            'columns' => collect($report->columns())->map(fn ($c, $k) => ['key' => $k, 'label' => $c[$locale] ?? $c['en'], 'type' => $c['type']])->values(),
            'rows' => array_slice($rows, 0, self::SCREEN_LIMIT),
            'row_count' => count($rows),
            'truncated' => count($rows) > self::SCREEN_LIMIT,
            'totals' => $report->totals($rows),
        ]]);
    }

    /** POST /reports/{key}/exports {format, ...filters}: small exports are made at once, large ones in the background. */
    public function export(Request $request, string $key): JsonResponse
    {
        $request->validate(['format' => ['required', Rule::in(array_keys(ExportWriter::FORMATS))]]);
        [$report, $filters, $schoolIds] = $this->report($request, $key);

        $job = ExportJob::query()->create([
            'requested_by_id' => $request->user()->id,
            'report' => $report::key(),
            'format' => $request->input('format'),
            'filters' => $filters + ['_locale' => app()->getLocale(), '_schools' => $schoolIds],
            'status' => 'QUEUED',
        ]);

        if ($report->count() <= (int) config('preschool.exports.sync_limit', 3000)) {
            $this->service->run($job, $request->user());
        } else {
            GenerateExport::dispatch($job->tenant_id, $job->id);
        }

        return response()->json(['data' => $this->present($job->refresh())], 201);
    }

    /** GET /exports: this user's recent exports. */
    public function exports(Request $request): JsonResponse
    {
        return response()->json(['data' => ExportJob::query()->where('requested_by_id', $request->user()->id)
            ->orderByDesc('created_at')->limit(30)->get()->map(fn ($j) => $this->present($j))]);
    }

    /** GET /exports/{exportJob}/download: only the person who asked for it. */
    public function download(Request $request, ExportJob $exportJob): Response
    {
        abort_unless($exportJob->requested_by_id === $request->user()->id, 404);
        abort_unless($exportJob->status === 'DONE' && $exportJob->storage_key && $exportJob->expires_at?->isFuture(), 410, 'This export is no longer available.');

        $name = str_replace('.', '-', $exportJob->report).'-'.$exportJob->created_at->setTimezone('Asia/Dubai')->format('Y-m-d').'.'.$exportJob->format;

        return Storage::disk(ReportService::disk())->download($exportJob->storage_key, $name, ['Content-Type' => ExportWriter::FORMATS[$exportJob->format]]);
    }

    /** @return array{0: Report, 1: array, 2: ?array} */
    private function report(Request $request, string $key): array
    {
        $class = ReportRegistry::find($key) ?? abort(404);
        abort_unless($request->user()->hasPermission($class::permission()), 403, __('messages.forbidden'));

        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'school_id' => ['nullable', 'uuid'],
        ] + $class::rules());
        if (! empty($filters['from']) && ! empty($filters['to']) && now()->parse($filters['from'])->diffInDays($filters['to']) > 366) {
            abort(422, 'Choose a period of one year or less.');
        }

        $context = TenantContext::current();
        $schoolId = $filters['school_id'] ?? null;
        abort_unless($context->canAccessSchool($schoolId), 404);
        $schoolIds = $schoolId ? [$schoolId] : $context->schoolIds();

        return [$this->service->make($class, $request->user(), $schoolIds, $filters), $filters, $schoolIds];
    }

    private function present(ExportJob $job): array
    {
        return $job->only(['id', 'report', 'format', 'status', 'row_count', 'error', 'expires_at', 'created_at']) + [
            'filters' => collect($job->filters ?? [])->reject(fn ($v, $k) => str_starts_with($k, '_'))->all(),
        ];
    }
}
