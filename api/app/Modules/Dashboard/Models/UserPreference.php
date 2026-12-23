<?php

namespace App\Modules\Dashboard\Models;

use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class UserPreference extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'user_preferences';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
