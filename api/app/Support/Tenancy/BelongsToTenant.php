<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tenant isolation for Eloquent models.
 *
 * - every query is filtered by the current tenant (TenantScope);
 * - tenant_id is filled from the context on create and can never be changed;
 * - writing a row for another tenant throws.
 *
 * Models whose tenant_id is nullable (system roles, platform admins, system
 * message templates) set `protected static bool $tenantNullable = true`; for
 * them reads also include the platform rows.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model) {
            $context = app(TenantContext::class);
            $current = $model->getAttribute('tenant_id');

            if ($current === null && $context->check()) {
                $model->setAttribute('tenant_id', $context->id());

                return;
            }

            if ($current !== null && $context->check() && $current !== $context->id() && ! $context->isBypassed()) {
                throw new TenantViolation('Cannot create a '.class_basename($model).' for another tenant.');
            }

            if ($current === null && ! static::allowsPlatformRows() && ! $context->isBypassed()) {
                throw new TenantViolation('No tenant in context while creating '.class_basename($model).'.');
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('tenant_id')) {
                throw new TenantViolation('tenant_id cannot be changed.');
            }
        });
    }

    public static function allowsPlatformRows(): bool
    {
        return property_exists(static::class, 'tenantNullable') && static::$tenantNullable;
    }

    /**
     * Restrict a query to the schools the current user may access. Rows with
     * no school (tenant-wide) stay visible.
     */
    public function scopeForAllowedSchools(Builder $query, string $column = 'school_id'): Builder
    {
        $schoolIds = app(TenantContext::class)->schoolIds();

        if ($schoolIds === null) {
            return $query;
        }

        $qualified = $query->getModel()->qualifyColumn($column);

        return $query->where(fn (Builder $q) => $q->whereIn($qualified, $schoolIds)->orWhereNull($qualified));
    }
}
