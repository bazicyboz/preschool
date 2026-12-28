<?php

namespace App\Modules\Daycare\Models;

use App\Modules\Facility\Models\Room;
use App\Modules\Students\Models\Student;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DaycareEnrolment extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'daycare_enrolments';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['weekdays' => 'array', 'start_date' => 'date', 'end_date' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(DaycarePackage::class, 'package_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(DaycareInvoice::class, 'enrolment_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(DaycareVisit::class, 'enrolment_id');
    }
}
