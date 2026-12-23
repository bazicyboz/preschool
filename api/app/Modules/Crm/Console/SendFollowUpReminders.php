<?php

namespace App\Modules\Crm\Console;

use App\Modules\Crm\Models\FollowUp;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Notifications\FollowUpDue;
use App\Modules\Iam\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Runs every minute from the scheduler: emails the assignee when a follow-up's reminder time arrives. */
class SendFollowUpReminders extends Command
{
    protected $signature = 'crm:send-follow-up-reminders';

    protected $description = 'Send reminders for follow-ups whose reminder time has arrived';

    public function handle(): int
    {
        $context = TenantContext::current();
        $due = $context->withoutTenancy(fn () => FollowUp::query()
            ->where('status', 'PENDING')->whereNull('reminder_sent_at')
            ->where(fn ($q) => $q->where('remind_at', '<=', now())->orWhere(fn ($w) => $w->whereNull('remind_at')->where('due_at', '<=', now()->addMinutes(15))))
            ->limit(500)->get());

        foreach ($due as $followUp) {
            $context->run($followUp->tenant_id, function () use ($followUp) {
                $lead = Lead::query()->find($followUp->lead_id);
                $user = User::query()->where('status', 'ACTIVE')->find($followUp->assigned_to_id);
                if ($lead && $user) {
                    $user->notify(new FollowUpDue($followUp, $lead));
                }
                $followUp->forceFill(['reminder_sent_at' => now()])->saveQuietly();
            });
        }

        $this->info("Sent {$due->count()} reminder(s).");

        return self::SUCCESS;
    }
}
