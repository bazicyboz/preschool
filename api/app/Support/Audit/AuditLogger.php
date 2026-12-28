<?php

namespace App\Support\Audit;

use App\Modules\Iam\Models\AuditLog;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    private const ALWAYS_REDACT = ['password_hash', 'token_hash', 'code_hash', 'remember_token'];

    public static function model(string $action, Model $model, ?array $before, ?array $after): void
    {
        $redact = array_merge(self::ALWAYS_REDACT, $model->getHidden());

        static::write(
            action: $action,
            entityType: class_basename($model),
            entityId: (string) $model->getKey(),
            tenantId: (array_key_exists('tenant_id', $model->getAttributes()) ? $model->getAttribute('tenant_id') : null)
                ?? ($model instanceof Tenant ? (string) $model->getKey() : null)
                ?? app(TenantContext::class)->id(),
            before: $before === null ? null : static::redact($before, $redact),
            after: $after === null ? null : static::redact($after, $redact),
        );
    }

    public static function write(
        string $action,
        string $entityType,
        ?string $entityId = null,
        ?string $tenantId = null,
        ?array $before = null,
        ?array $after = null,
        ?string $actorId = null,
    ): void {
        $request = app()->bound('request') ? request() : null;
        $context = app(TenantContext::class);
        $actorId ??= $context->user()?->getKey() ?? (Auth::hasUser() ? Auth::id() : null);

        app(TenantContext::class)->withoutTenancy(fn () => AuditLog::query()->insert([
            'tenant_id' => $tenantId ?? $context->id(),
            'actor_user_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            'after' => $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 1000) : null,
            'request_id' => $request?->attributes->get('request_id'),
            'created_at' => now()->format('Y-m-d H:i:s.v'),
        ]));
    }

    private static function redact(array $values, array $keys): array
    {
        foreach ($values as $key => $value) {
            if (in_array($key, $keys, true) || str_ends_with((string) $key, '_encrypted')) {
                $values[$key] = '[redacted]';
            }
        }
        unset($values['tenant_key'], $values['school_key'], $values['active_flag']);

        return $values;
    }
}
