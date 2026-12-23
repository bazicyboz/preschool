<?php

namespace App\Modules\Iam\Models;

use App\Support\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OtpCode extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'otp_codes';

    protected $guarded = ['id'];

    protected $hidden = ['code_hash'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'channel' => ['EMAIL', 'SMS', 'WHATSAPP', 'IN_APP', 'PUSH'],
        'purpose' => ['LOGIN', 'VERIFY_PHONE', 'VERIFY_EMAIL', 'TWO_FACTOR'],
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
