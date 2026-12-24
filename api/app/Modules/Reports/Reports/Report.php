<?php

namespace App\Modules\Reports\Reports;

use App\Modules\Iam\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * One report: its title, the permission it needs on top of
 * reports.report.read, its columns, extra filters and rows. Every report is
 * scoped to the tenant and to the branches the user can see.
 */
abstract class Report
{
    /** Column types: text, int, money, percent, date. */
    public const TYPES = ['text', 'int', 'money', 'percent', 'date'];

    public string $tenantId;

    public ?array $schoolIds;

    public string $from;

    public string $to;

    public array $filters = [];

    abstract public static function key(): string;

    /** The module permission a user also needs, e.g. finance.invoice.read. */
    abstract public static function permission(): string;

    /** @return array{en: string, ar: string} */
    abstract public static function title(): array;

    /** @return array<string, array{en: string, ar: string, type: string, total?: bool}> */
    abstract public function columns(): array;

    /** @return iterable<array<string, mixed>> */
    abstract public function rows(): iterable;

    /** Extra validation rules for this report's own filters. */
    public static function rules(): array
    {
        return [];
    }

    /** Whether the report uses the from/to period (false for point-in-time reports). */
    public static function usesPeriod(): bool
    {
        return true;
    }

    public function prepare(User $user, ?array $schoolIds, array $filters): static
    {
        $this->tenantId = $user->tenant_id;
        $this->schoolIds = $schoolIds;
        $today = now('Asia/Dubai');
        $this->from = $filters['from'] ?? $today->copy()->startOfMonth()->toDateString();
        $this->to = $filters['to'] ?? $today->toDateString();
        $this->filters = $filters;

        return $this;
    }

    public function count(): int
    {
        return is_countable($rows = $this->rows()) ? count($rows) : iterator_count($rows);
    }

    /** Sums of the columns marked total. */
    public function totals(iterable $rows): array
    {
        $sums = [];
        foreach ($this->columns() as $key => $column) {
            if ($column['total'] ?? false) {
                $sums[$key] = 0;
            }
        }
        foreach ($rows as $row) {
            foreach ($sums as $key => $sum) {
                $sums[$key] = $sum + (float) ($row[$key] ?? 0);
            }
        }

        return array_map(fn ($v) => round($v, 2), $sums);
    }

    protected function schools(Builder $query, string $column = 'school_id'): Builder
    {
        return $this->schoolIds === null ? $query : $query->whereIn($column, $this->schoolIds);
    }

    /** Start and end of the period in UTC, as stored. */
    protected function periodUtc(): array
    {
        return [
            Carbon::parse($this->from, 'Asia/Dubai')->startOfDay()->utc()->format('Y-m-d H:i:s.v'),
            Carbon::parse($this->to, 'Asia/Dubai')->endOfDay()->utc()->format('Y-m-d H:i:s.v'),
        ];
    }

    protected static function pct(float $part, float $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }
}
