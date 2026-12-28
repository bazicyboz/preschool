<?php

namespace App\Modules\Daycare\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DaycareVisit extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'daycare_visits';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(DaycareEnrolment::class, 'enrolment_id');
    }
}
