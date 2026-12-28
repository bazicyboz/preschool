<?php

namespace App\Modules\Crm\Models;

use App\Modules\Tenancy\Models\School;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Facebook page (and its Instagram account) whose lead ads send leads into the CRM. */
class MetaLeadConnection extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'meta_lead_connections';

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['app_secret_encrypted', 'page_access_token_encrypted'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_lead_at' => 'datetime',
            'leads_received' => 'integer',
            'app_secret_encrypted' => 'encrypted',
            'page_access_token_encrypted' => 'encrypted',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id');
    }
}
