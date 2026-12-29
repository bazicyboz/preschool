<?php

namespace App\Modules\Finance\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class StudentServiceBill extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'student_service_bills';

    protected $guarded = ['id', 'tenant_id'];
}
