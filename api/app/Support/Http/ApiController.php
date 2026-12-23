<?php

namespace App\Support\Http;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Base controller: list endpoints accept ?filter[field]=value,
 * ?search=text, ?sort=field or ?sort=-field and ?page= / ?per_page=.
 */
abstract class ApiController
{
    /**
     * @param  array<int, string>  $filters  columns allowed in ?filter[...]
     * @param  array<int, string>  $sorts  columns allowed in ?sort=
     * @param  array<int, string>  $searchable  columns matched by ?search=
     */
    protected function listQuery(
        Request $request,
        Builder $query,
        array $filters = [],
        array $sorts = ['created_at'],
        array $searchable = [],
        string $defaultSort = '-created_at',
    ): LengthAwarePaginator {
        foreach ((array) $request->query('filter', []) as $field => $value) {
            if (! in_array($field, $filters, true) || $value === null || $value === '') {
                continue;
            }
            $values = is_array($value) ? $value : explode(',', (string) $value);
            $query->whereIn($query->getModel()->qualifyColumn($field), $values);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '' && $searchable !== []) {
            $query->where(function (Builder $q) use ($searchable, $search) {
                foreach ($searchable as $column) {
                    $q->orWhere($q->getModel()->qualifyColumn($column), 'like', '%'.addcslashes($search, '%_\\').'%');
                }
            });
        }

        $sort = (string) $request->query('sort', $defaultSort);
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        if (in_array($column, $sorts, true)) {
            $query->orderBy($query->getModel()->qualifyColumn($column), $direction);
        }
        $query->orderBy($query->getModel()->getQualifiedKeyName());

        $perPage = min(max((int) $request->query('per_page', config('preschool.pagination.default')), 1), config('preschool.pagination.max'));

        return $query->paginate($perPage)->withQueryString();
    }
}
