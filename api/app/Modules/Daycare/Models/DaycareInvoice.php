<?php

namespace App\Modules\Daycare\Models;

use App\Modules\Finance\Models\Invoice;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DaycareInvoice extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'daycare_invoices';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }
}
