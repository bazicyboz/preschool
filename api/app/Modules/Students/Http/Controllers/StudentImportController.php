<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Services\StudentImport;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Students from Excel: template, check (saves nothing), then import of the rows that passed. */
class StudentImportController
{
    public function __construct(private StudentImport $import) {}

    public function template(Request $request): StreamedResponse
    {
        $year = $this->year($request);
        $book = $this->import->template($year);

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), 'students-import-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function check(Request $request): JsonResponse
    {
        $year = $this->year($request);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:xlsx,xls,csv']]);
        $result = $this->import->check($request->file('file')->getRealPath(), $year);
        $token = Str::random(40);
        Cache::put($this->key($request, $token), ['rows' => $result['rows'], 'year' => $year], now()->addMinutes(30));

        return response()->json(['data' => [
            'token' => $token,
            'summary' => $result['summary'],
            'unreadable' => isset($result['error']),
            'rows' => collect($result['rows'])->map(fn ($r) => collect($r)->except('data')->all())->values(),
        ]]);
    }

    public function run(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:40']]);
        $saved = Cache::pull($this->key($request, $data['token']));
        abort_unless($saved, 422, __('messages.import_expired'));
        $user = $request->user();
        $result = $this->import->run($saved['rows'], $saved['year'], $user->hasPermission('students.medical.update'), $user->hasPermission('students.identity.update'));

        return response()->json(['data' => $result]);
    }

    private function year(Request $request): string
    {
        return $request->validate(['academic_year_id' => ['required', 'uuid', Rule::exists('academic_years', 'id')->where('tenant_id', TenantContext::current()->id())]])['academic_year_id'];
    }

    private function key(Request $request, string $token): string
    {
        return 'student-import:'.TenantContext::current()->id().':'.$request->user()->id.':'.$token;
    }
}
