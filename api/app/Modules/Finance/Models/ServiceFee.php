<?php

namespace App\Modules\Finance\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ServiceFee extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'service_fees';

    protected $guarded = ['id', 'tenant_id'];

    public const SERVICES = ['CLASS', 'DAYCARE', 'TRANSPORT'];
}
