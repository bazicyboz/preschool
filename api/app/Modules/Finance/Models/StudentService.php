<?php

namespace App\Modules\Finance\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class StudentService extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'student_services';

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'service' => ['CLASS', 'DAYCARE', 'TRANSPORT'],
        'plan' => ['MONTHLY', 'YEARLY'],
        'exemption' => ['NONE', 'FULL', 'PERCENT', 'FIXED'],
    ];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'exemption_from' => 'date:Y-m-d', 'exemption_to' => 'date:Y-m-d'];
    }
}
