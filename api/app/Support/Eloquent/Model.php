<?php

namespace App\Support\Eloquent;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Base model for every table in the schema.
 *
 * Timestamps are DATETIME(3) in UTC, so we keep millisecond precision and
 * serialize dates as ISO 8601 with a Z suffix.
 */
abstract class Model extends EloquentModel
{
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d\TH:i:s.v\Z');
    }
}
