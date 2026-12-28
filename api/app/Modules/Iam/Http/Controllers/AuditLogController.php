<?php

namespace App\Modules\Iam\Http\Controllers;

use App\Modules\Iam\Models\AuditLog;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Who added, changed, deleted, viewed or exported what, and when. */
class AuditLogController extends ApiController
{
    private const EXPORT_LIMIT = 5000;

    public function index(Request $request): AnonymousResourceCollection
    {
        return ModelResource::collection($this->listQuery(
            $request, $this->filtered($request)->with('actorUser:id,first_name,last_name,email'),
            filters: ['action', 'entity_type', 'entity_id', 'actor_user_id'],
            sorts: ['created_at', 'id'],
            defaultSort: '-created_at',
        ));
    }

    /** GET /audit-logs/export: the filtered log as an Excel file (newest first, up to 5,000 rows). */
    public function export(Request $request): StreamedResponse
    {
        $rows = $this->filtered($request)->with('actorUser:id,first_name,last_name,email')
            ->when($request->filled('filter.action'), fn ($q) => $q->whereIn('action', explode(',', (string) $request->input('filter.action'))))
            ->when($request->filled('filter.actor_user_id'), fn ($q) => $q->where('actor_user_id', $request->input('filter.actor_user_id')))
            ->when($request->filled('filter.entity_type'), fn ($q) => $q->whereIn('entity_type', explode(',', (string) $request->input('filter.entity_type'))))
            ->orderByDesc('created_at')->limit(self::EXPORT_LIMIT)->get();

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Audit log');
        $sheet->fromArray(['When (UTC)', 'Who', 'Action', 'Record type', 'Record', 'Changes', 'IP address'], null, 'A1');
        $line = 2;
        foreach ($rows as $row) {
            $who = $row->actorUser ? trim($row->actorUser->first_name.' '.$row->actorUser->last_name) ?: $row->actorUser->email : '';
            $sheet->fromArray(array_map(fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) ? "'".$v : $v, [
                $row->created_at?->format('Y-m-d H:i:s'), $who, $row->action, $row->entity_type, $row->entity_id, $this->changes($row), $row->ip_address,
            ]), null, "A{$line}");
            $line++;
        }
        foreach (range('A', 'G') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        AuditLogger::write('EXPORT', 'AuditLog', null, after: ['rows' => $rows->count(), 'filters' => $request->query()]);

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), 'audit-log-'.now()->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function filtered(Request $request): Builder
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return AuditLog::query()
            ->when($request->query('from'), fn ($q, $from) => $q->where('created_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->where('created_at', '<=', strlen((string) $to) === 10 ? $to.' 23:59:59.999' : $to));
    }

    private function changes(AuditLog $row): string
    {
        $before = $row->before ?? [];
        $after = $row->after ?? [];
        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));
        $skip = ['updated_at', 'created_at', 'id', 'tenant_id'];
        $parts = [];
        foreach ($keys as $k) {
            if (in_array($k, $skip, true)) {
                continue;
            }
            $b = $before[$k] ?? null;
            $a = $after[$k] ?? null;
            if ($b !== $a) {
                $parts[] = $k.': '.$this->flat($b).' → '.$this->flat($a);
            }
        }

        return mb_substr(implode('; ', $parts), 0, 30000);
    }

    private function flat(mixed $v): string
    {
        return match (true) {
            $v === null => '–',
            is_bool($v) => $v ? 'yes' : 'no',
            is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE),
            default => (string) $v,
        };
    }
}
