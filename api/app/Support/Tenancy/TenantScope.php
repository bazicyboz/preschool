<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Adds `tenant_id = ?` to every query on a tenant-owned model.
 *
 * With no tenant in context the scope matches nothing, so a code path that
 * forgot to set the tenant fails closed instead of reading every tenant.
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        $column = $model->qualifyColumn('tenant_id');

        if (! $context->check()) {
            $builder->whereRaw('1 = 0');

            return;
        }

        if ($model::allowsPlatformRows()) {
            $builder->where(fn (Builder $q) => $q->where($column, $context->id())->orWhereNull($column));

            return;
        }

        $builder->where($column, $context->id());
    }
}
