<?php

namespace App\Modules\Iam\Models;

use App\Support\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuthToken extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'auth_tokens';

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'type' => ['INVITE', 'PASSWORD_RESET', 'EMAIL_VERIFY'],
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
