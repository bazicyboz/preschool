<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Models\EnquiryForm;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\LeadSource;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * The short enquiry link for Instagram bios, stories and DM replies. It is an
 * enquiry form of its own; enquiries sent from it become leads filed under
 * the source the link carries (?source=instagram).
 */
class EnquiryLinkController
{
    public const NAME = 'Social media enquiry link';

    /** GET /enquiry-link */
    public function show(): JsonResponse
    {
        $form = EnquiryForm::query()->where('name', self::NAME)->first();
        $source = LeadSource::query()->where('key', 'instagram')->value('id');
        $count = $source ? Lead::query()->where('source_id', $source)->count() : 0;

        return response()->json(['data' => [
            'form' => $form?->only(['id', 'public_key', 'is_active']),
            'instagram_leads' => $count,
        ]]);
    }

    /** POST /enquiry-link: makes the link the first time. */
    public function store(): JsonResponse
    {
        $form = EnquiryForm::query()->where('name', self::NAME)->first();
        if (! $form) {
            $allowed = TenantContext::current()->schoolIds();
            $school = School::query()->when($allowed !== null, fn ($q) => $q->whereIn('id', $allowed))->orderBy('created_at')->value('id');
            $tenant = Tenant::query()->find(TenantContext::current()->id());
            $form = EnquiryForm::query()->create([
                'school_id' => $school,
                'name' => self::NAME,
                'public_key' => Str::lower(Str::random(20)),
                'allowed_origins' => [],
                'fields' => ['children', 'start', 'interests'],
                'consent_text' => ($tenant?->name ?? 'The nursery').' may call or message me about this enquiry.',
                'consent_version' => 'link-1',
                'is_active' => true,
            ]);
        }

        return $this->show();
    }
}
