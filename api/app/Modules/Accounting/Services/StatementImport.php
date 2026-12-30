<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\BankAccount;
use App\Modules\Accounting\Models\BankStatementLine;
use App\Modules\Accounting\Models\JournalLine;
use App\Support\Money\Money;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Reads a bank statement (Excel or CSV as banks export it), saves its lines
 * once each, and pairs them with the ledger by amount and date.
 */
class StatementImport
{
    private const MAX_ROWS = 3000;

    private const HEADS = [
        'date' => ['transaction date', 'txn date', 'value date', 'posting date', 'date'],
        'description' => ['description', 'narration', 'details', 'particulars', 'transaction details', 'remarks', 'memo'],
        'reference' => ['reference', 'ref', 'cheque', 'chq', 'reference no'],
        'amount' => ['amount', 'transaction amount', 'amount (aed)'],
        'debit' => ['debit', 'withdrawal', 'withdrawals', 'money out', 'paid out', 'dr'],
        'credit' => ['credit', 'deposit', 'deposits', 'money in', 'paid in', 'cr'],
    ];

    /** @return array{rows: list<array{date:string, description:?string, reference:?string, fils:int}>, error?: string} */
    public function read(string $path, string $extension = 'xlsx'): array
    {
        try {
            if (in_array(strtolower($extension), ['csv', 'txt'], true)) {
                $head = (string) file_get_contents($path, false, null, 0, 8192);
                $counts = array_map(fn ($d) => substr_count($head, $d), [',' => ',', ';' => ';', "\t" => "\t"]);
                $reader = IOFactory::createReader('Csv');
                $reader->setDelimiter((string) array_search(max($counts), $counts, true));
            } else {
                $reader = IOFactory::createReaderForFile($path);
            }
            $raw = $reader->load($path)->getSheet(0)->toArray(null, true, false, false);
        } catch (Throwable) {
            return ['rows' => [], 'error' => 'unreadable'];
        }
        [$at, $map] = $this->header($raw);
        if ($at === null) {
            return ['rows' => [], 'error' => 'no_header'];
        }
        $rows = [];
        foreach (array_slice($raw, $at + 1) as $cells) {
            $date = $this->date($cells[$map['date']] ?? null);
            if (! $date) {
                continue;
            }
            if (isset($map['amount'])) {
                $fils = $this->money($cells[$map['amount']] ?? null);
            } else {
                $fils = $this->money($cells[$map['credit'] ?? -1] ?? null) - abs($this->money($cells[$map['debit'] ?? -1] ?? null));
            }
            if ($fils === 0) {
                continue;
            }
            $rows[] = [
                'date' => $date,
                'description' => isset($map['description']) ? mb_substr(trim((string) $cells[$map['description']]), 0, 250) ?: null : null,
                'reference' => isset($map['reference']) ? mb_substr(trim((string) $cells[$map['reference']]), 0, 80) ?: null : null,
                'fils' => $fils,
            ];
            if (count($rows) >= self::MAX_ROWS) {
                break;
            }
        }

        return ['rows' => $rows];
    }

    /** Saves new lines (a line seen before is skipped) and matches them. */
    public function import(BankAccount $bank, array $rows): array
    {
        $seen = [];
        $added = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $base = $row['date'].'|'.$row['fils'].'|'.mb_strtolower((string) $row['description']).'|'.$row['reference'];
            $seen[$base] = ($seen[$base] ?? 0) + 1;
            $key = sha1($base.'|'.$seen[$base]);
            if (BankStatementLine::query()->where('bank_account_id', $bank->id)->where('line_key', $key)->exists()) {
                $skipped++;

                continue;
            }
            BankStatementLine::query()->create([
                'bank_account_id' => $bank->id, 'date' => $row['date'], 'description' => $row['description'], 'reference' => $row['reference'],
                'amount' => Money::format($row['fils']), 'line_key' => $key, 'status' => 'UNMATCHED',
            ]);
            $added++;
        }

        return ['added' => $added, 'skipped' => $skipped, 'matched' => $this->autoMatch($bank)];
    }

    /** Pairs each unmatched line with one ledger line of the same amount within five days, nearest date first. */
    public function autoMatch(BankAccount $bank): int
    {
        $taken = BankStatementLine::query()->whereNotNull('journal_line_id')->pluck('journal_line_id')->flip()->all();
        $matched = 0;
        $lines = BankStatementLine::query()->where('bank_account_id', $bank->id)->where('status', 'UNMATCHED')->orderBy('date')->get();
        foreach ($lines as $line) {
            $fils = Money::toFils($line->amount);
            $from = $line->date->copy()->subDays(5)->toDateString();
            $to = $line->date->copy()->addDays(5)->toDateString();
            $candidate = JournalLine::query()->where('ledger_account_id', $bank->ledger_account_id)->whereBetween('date', [$from, $to])
                ->where($fils > 0 ? 'debit' : 'credit', Money::format(abs($fils)))->get()
                ->reject(fn ($j) => isset($taken[$j->id]))
                ->sortBy(fn ($j) => abs(Carbon::parse($j->date)->diffInDays($line->date)))->first();
            if ($candidate) {
                $line->forceFill(['journal_line_id' => $candidate->id, 'status' => 'MATCHED'])->save();
                $taken[$candidate->id] = true;
                $matched++;
            }
        }

        return $matched;
    }

    /** Finds the heading row and which column holds what. */
    private function header(array $raw): array
    {
        foreach (array_slice($raw, 0, 25, true) as $i => $cells) {
            $map = [];
            foreach ($cells as $c => $cell) {
                $text = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $cell)));
                foreach (self::HEADS as $key => $names) {
                    if (! isset($map[$key]) && in_array($text, $names, true)) {
                        $map[$key] = $c;
                    }
                }
            }
            if (isset($map['date']) && (isset($map['amount']) || isset($map['debit']) || isset($map['credit']))) {
                return [$i, $map];
            }
        }

        return [null, []];
    }

    private function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value) && $value > 20000 && $value < 80000) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }
        $text = trim((string) $value);
        foreach (['d/m/Y', 'd-m-Y', 'd.m.Y', 'd/m/y', 'd-m-y', 'Y-m-d', 'd M Y', 'd-M-Y', 'd M y', 'd-M-y', 'Y/m/d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, preg_replace('/\s+\d{1,2}:\d{2}(:\d{2})?.*$/', '', $text));
                if ($date && $date->year > 2000 && $date->year < 2100) {
                    return $date->toDateString();
                }
            } catch (Throwable) {
            }
        }

        return null;
    }

    private function money(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (is_int($value) || is_float($value)) {
            return (int) round($value * 100);
        }
        $text = strtoupper(trim((string) $value));
        $negative = str_starts_with($text, '-') || (str_starts_with($text, '(') && str_ends_with($text, ')')) || str_ends_with($text, 'DR');
        $digits = preg_replace('/[^\d.]/', '', $text);
        if ($digits === '' || ! is_numeric($digits)) {
            return 0;
        }
        $fils = (int) round(((float) $digits) * 100);

        return $negative ? -$fils : $fils;
    }
}
