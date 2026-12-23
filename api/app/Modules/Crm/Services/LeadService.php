<?php

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\FollowUp;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\LeadActivity;
use App\Modules\Crm\Models\PipelineStage;
use App\Modules\Iam\Models\User;
use App\Support\Numbering\NumberSequence;
use App\Support\Phone\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeadService
{
    public function __construct(private NumberSequence $numbers) {}

    /**
     * @param  array<string, mixed>  $data  lead columns
     * @param  list<array<string, mixed>>  $children
     */
    public function create(array $data, array $children = []): Lead
    {
        return DB::transaction(function () use ($data, $children) {
            $data['phone_normalized'] = PhoneNumber::normalize($data['phone'] ?? null);
            $data['stage_id'] ??= $this->defaultStage()->id;
            $data['created_by_id'] ??= TenantContext::current()->user()?->id;

            $lead = Lead::query()->create($data + ['lead_no' => $this->numbers->next('lead'), 'status' => 'OPEN']);

            foreach ($children as $child) {
                $lead->children()->create($child);
            }

            return $lead;
        });
    }

    public function update(Lead $lead, array $data): Lead
    {
        return DB::transaction(function () use ($lead, $data) {
            if (array_key_exists('phone', $data)) {
                $data['phone_normalized'] = PhoneNumber::normalize($data['phone']);
            }

            $stageId = $data['stage_id'] ?? null;
            unset($data['stage_id']);
            $lead->fill($data)->save();

            if ($stageId !== null && $stageId !== $lead->stage_id) {
                $this->moveToStage($lead, PipelineStage::query()->findOrFail($stageId), $data['lost_reason'] ?? null);
            }

            return $lead;
        });
    }

    public function moveToStage(Lead $lead, PipelineStage $stage, ?string $lostReason = null): void
    {
        if ($stage->is_lost && ! ($lostReason ?? $lead->lost_reason)) {
            throw ValidationException::withMessages(['lost_reason' => ['Give a reason when marking a lead as lost.']]);
        }

        $from = $lead->stage_id;
        $lead->forceFill([
            'stage_id' => $stage->id,
            'status' => $stage->is_lost ? 'LOST' : ($stage->is_won ? 'CONVERTED' : ($lead->status === 'DUPLICATE' ? 'DUPLICATE' : 'OPEN')),
            'lost_reason' => $stage->is_lost ? ($lostReason ?? $lead->lost_reason) : $lead->lost_reason,
            'converted_at' => $stage->is_won ? ($lead->converted_at ?? now()) : $lead->converted_at,
        ])->save();

        $this->log($lead, 'STAGE_CHANGE', ['from_stage_id' => $from, 'to_stage_id' => $stage->id, 'subject' => 'Moved to '.$stage->name_en]);
    }

    public function assign(Lead $lead, User $assignee): void
    {
        $from = $lead->assigned_to_id;
        $lead->forceFill(['assigned_to_id' => $assignee->id])->save();
        FollowUp::query()->where('lead_id', $lead->id)->where('status', 'PENDING')->where('assigned_to_id', $from)
            ->get()->each(fn (FollowUp $f) => $f->forceFill(['assigned_to_id' => $assignee->id])->save());

        $this->log($lead, 'ASSIGNMENT', [
            'subject' => 'Assigned to '.$assignee->fullName(),
            'metadata' => ['from_user_id' => $from, 'to_user_id' => $assignee->id],
        ]);
    }

    /**
     * Merge $duplicate into $target: children, activities and follow-ups move
     * to the target, missing contact details are copied over, and the
     * duplicate is kept (status DUPLICATE) so its history stays traceable.
     */
    public function merge(Lead $duplicate, Lead $target): Lead
    {
        if ($duplicate->is($target)) {
            throw ValidationException::withMessages(['into_lead_id' => [__('messages.merge_same_lead')]]);
        }

        return DB::transaction(function () use ($duplicate, $target) {
            foreach (['email', 'phone', 'phone_normalized', 'parent_last_name', 'parent_name_ar', 'nationality', 'area', 'source_id', 'school_id'] as $field) {
                if ($target->{$field} === null && $duplicate->{$field} !== null) {
                    $target->{$field} = $duplicate->{$field};
                }
            }
            $target->save();

            foreach ([$duplicate->children()->get(), $duplicate->activities()->get(), $duplicate->followUps()->get()] as $rows) {
                $rows->each(fn ($row) => $row->forceFill(['lead_id' => $target->id])->save());
            }

            $duplicate->forceFill(['status' => 'DUPLICATE', 'duplicate_of_id' => $target->id, 'next_follow_up_at' => null])->save();
            $this->log($target, 'NOTE', ['subject' => "Merged lead {$duplicate->lead_no} into this lead", 'metadata' => ['merged_lead_id' => $duplicate->id]]);
            $this->refreshNextFollowUp($target);

            return $target;
        });
    }

    /** Open leads that share the phone number or email. */
    public function duplicatesOf(?string $phone, ?string $email, ?string $exceptId = null): Collection
    {
        $normalized = PhoneNumber::normalize($phone);

        if (! $normalized && ! $email) {
            return new Collection;
        }

        return Lead::query()
            ->where(fn ($q) => $q
                ->when($normalized, fn ($w) => $w->orWhere('phone_normalized', $normalized))
                ->when($email, fn ($w) => $w->orWhere('email', $email)))
            ->where('status', '!=', 'DUPLICATE')
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->forAllowedSchools()
            ->orderBy('created_at')
            ->get(['id', 'lead_no', 'parent_first_name', 'parent_last_name', 'email', 'phone', 'status', 'stage_id', 'created_at']);
    }

    public function log(Lead $lead, string $type, array $attributes = []): LeadActivity
    {
        return $lead->activities()->create($attributes + [
            'type' => $type,
            'actor_id' => TenantContext::current()->user()?->id,
            'occurred_at' => now(),
        ]);
    }

    public function refreshNextFollowUp(Lead $lead): void
    {
        $next = FollowUp::query()->where('lead_id', $lead->id)->where('status', 'PENDING')->min('due_at');
        $lead->forceFill(['next_follow_up_at' => $next])->save();
    }

    public function defaultStage(): PipelineStage
    {
        return PipelineStage::query()->where('is_lost', false)->where('is_won', false)->orderBy('sequence')->first()
            ?? throw ValidationException::withMessages(['stage_id' => ['Set up pipeline stages first.']]);
    }
}
