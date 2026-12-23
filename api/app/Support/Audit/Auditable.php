<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Writes an audit_logs row for every create, update, delete and restore.
 * Hidden attributes (password and token hashes, encrypted ID numbers) are
 * redacted, and updates store only the changed columns.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $m) => AuditLogger::model('CREATE', $m, null, $m->getAttributes()));

        static::updated(function (Model $m) {
            $changes = $m->getChanges();
            unset($changes['updated_at']);
            if ($changes === []) {
                return;
            }
            $before = array_intersect_key($m->getOriginal(), $changes);
            AuditLogger::model('UPDATE', $m, $before, $changes);
        });

        static::deleted(fn (Model $m) => AuditLogger::model('DELETE', $m, $m->getAttributes(), null));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn (Model $m) => AuditLogger::model('RESTORE', $m, null, $m->getAttributes()));
        }
    }
}
