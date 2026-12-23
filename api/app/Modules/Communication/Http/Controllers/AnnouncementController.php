<?php

namespace App\Modules\Communication\Http\Controllers;

use App\Modules\Communication\Models\Announcement;
use App\Modules\Communication\Services\AnnouncementPublisher;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AnnouncementController extends ApiController
{
    public function __construct(private AnnouncementPublisher $publisher) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ModelResource::collection($this->listQuery(
            $request, Announcement::query()->with('audiences')->forAllowedSchools(),
            filters: ['school_id', 'is_pinned'], sorts: ['publish_at', 'created_at'], searchable: ['title_en', 'title_ar'],
        ));
    }

    /**
     * POST /announcements. Sent at once when publish_at is empty or past;
     * otherwise the scheduler sends it (communication:publish-announcements).
     */
    public function store(Request $request): JsonResponse
    {
        $tenant = TenantContext::current()->id();
        $data = $request->validate([
            'school_id' => ['nullable', 'uuid', Rule::exists('schools', 'id')->where('tenant_id', $tenant)],
            'title_en' => ['required', 'string', 'max:200'],
            'title_ar' => ['nullable', 'string', 'max:200'],
            'body_en' => ['required', 'string', 'max:10000'],
            'body_ar' => ['nullable', 'string', 'max:10000'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::in(['IN_APP', 'EMAIL'])],
            'publish_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:publish_at'],
            'is_pinned' => ['sometimes', 'boolean'],
            'audiences' => ['required', 'array', 'min:1'],
            'audiences.*.audience_type' => ['required', Rule::in(['ALL', 'SCHOOL', 'PROGRAM', 'SECTION', 'STAFF', 'PARENTS', 'ROLE'])],
            'audiences.*.target_id' => ['nullable', 'uuid', 'required_if:audiences.*.audience_type,SCHOOL,PROGRAM,SECTION,ROLE'],
        ]);
        $context = TenantContext::current();
        abort_if(($data['school_id'] ?? null) === null && $context->schoolIds() !== null, 422, __('messages.school_not_allowed'));
        abort_unless($context->canAccessSchool($data['school_id'] ?? null), 422, __('messages.school_not_allowed'));

        $announcement = DB::transaction(function () use ($data, $request) {
            $announcement = Announcement::query()->create(collect($data)->except('audiences')->all() + ['created_by_id' => $request->user()->id]);
            foreach ($data['audiences'] as $audience) {
                $announcement->audiences()->create($audience);
            }

            return $announcement;
        });

        $sent = null;
        if ($announcement->publish_at === null || $announcement->publish_at->isPast()) {
            $sent = $this->publisher->publish($announcement);
        }

        return response()->json(['data' => $announcement->load('audiences'), 'recipients' => $sent], 201);
    }
}
