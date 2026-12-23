<?php

namespace App\Modules\Tenancy\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use Auditable, HasFactory, HasUuids, SoftDeletes;

    protected $table = 'tenants';

    protected $guarded = ['id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'status' => ['TRIAL', 'ACTIVE', 'SUSPENDED', 'CANCELLED'],
        'default_locale' => ['en', 'ar'],
    ];
}
