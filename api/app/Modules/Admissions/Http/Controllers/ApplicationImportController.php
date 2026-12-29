<?php

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Services\AdmissionService;
use App\Modules\Admissions\Services\ApplicationImport;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Applications from a registration export: template, check (saves nothing), then import. */
class ApplicationImportController
{
    public function __construct(private ApplicationImport $import, private AdmissionService $admissions) {}

    public function template(): StreamedResponse
    {
        $book = $this->import->template();

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), 'applications-upload-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function check(Request $request): JsonResponse
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv,txt'],
            'school_id' => ['required', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', $tenant)],
            'classes' => ['nullable', 'array'],
            'classes.*' => ['nullable', 'uuid'],
        ]);
        abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 403);
        $map = collect($data['classes'] ?? [])->filter()->mapWithKeys(fn ($id, $value) => [mb_strtolower(trim((string) $value)) => $id])->all();
        $result = $this->import->check($request->file('file')->getRealPath(), $map);
        $token = Str::random(40);
        $name = mb_substr($request->file('file')->getClientOriginalName(), 0, 120);
        Cache::put($this->key($request, $token), ['result' => $result, 'school_id' => $data['school_id'], 'year' => $data['academic_year_id'], 'file' => $name], now()->addMinutes(30));

        return response()->json(['data' => [
            'token' => $token,
            'error' => $result['error'] ?? null,
            'summary' => $result['summary'],
            'classes' => $result['classes'],
            'rows' => collect($result['rows'])->map(fn ($r) => collect($r)->except(['data', 'source'])->all())->values(),
        ]]);
    }

    public function run(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:40']]);
        $saved = Cache::pull($this->key($request, $data['token']));
        abort_unless($saved, 422, __('messages.import_expired'));
        $result = $this->import->run($saved['result'], $saved['school_id'], $saved['year'], $saved['file'], $this->admissions);

        return response()->json(['data' => $result]);
    }

    private function key(Request $request, string $token): string
    {
        return 'application-import:'.TenantContext::current()->id().':'.$request->user()->id.':'.$token;
    }
}
