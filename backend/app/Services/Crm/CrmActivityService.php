<?php

namespace App\Services\Crm;

use App\Models\CrmActivity;
use App\Models\CrmLead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Activity scheduling, completion, rescheduling, overdue tracking, and calendar feeds.
 */
class CrmActivityService
{
    public function create(array $data, User $actor): CrmActivity
    {
        $companyId = (int) $actor->company_id;

        return DB::transaction(function () use ($data, $actor, $companyId): CrmActivity {
            $activity = CrmActivity::withoutGlobalScopes()->create([
                'company_id' => $companyId,
                'lead_id' => $data['lead_id'] ?? null,
                'partner_id' => $data['partner_id'] ?? null,
                'activity_type_id' => $data['activity_type_id'] ?? null,
                'activity_type' => $data['activity_type'] ?? 'todo',
                'summary' => $data['summary'],
                'description' => $data['description'] ?? null,
                'status' => 'planned',
                'priority' => $data['priority'] ?? 'normal',
                'scheduled_start' => $data['scheduled_start'] ?? ($data['due_at'] ?? null),
                'scheduled_end' => $data['scheduled_end'] ?? null,
                'due_at' => $data['due_at'] ?? ($data['scheduled_start'] ?? now()->addDay()),
                'reminder_at' => $data['reminder_at'] ?? null,
                'is_all_day' => (bool) ($data['is_all_day'] ?? false),
                'location' => $data['location'] ?? null,
                'user_id' => $data['user_id'] ?? $actor->id,
                'created_by' => $actor->id,
            ]);

            if ($activity->lead_id) {
                $this->syncLeadNextActivity((int) $activity->lead_id);
            }

            CrmAudit::log('activity_created', 'crm_activity', $activity->id, null, CrmAudit::snapshot($activity), $actor->id, $companyId);

            if ($activity->user_id && (int) $activity->user_id !== (int) $actor->id) {
                CrmAudit::notify(
                    $companyId,
                    (int) $activity->user_id,
                    'Activity Scheduled',
                    "New {$activity->activity_type}: {$activity->summary}",
                    'info',
                    'crm_activity',
                    $activity->id
                );
            }

            return $activity->fresh(['lead', 'partner', 'activityType', 'user']);
        });
    }

    public function complete(CrmActivity $activity, User $actor, ?string $outcome = null): CrmActivity
    {
        return DB::transaction(function () use ($activity, $actor, $outcome): CrmActivity {
            $before = CrmAudit::snapshot($activity);
            $activity->status = 'completed';
            $activity->completed_at = now();
            $activity->completed_by = $actor->id;
            if ($outcome !== null) {
                $activity->outcome = $outcome;
            }
            $activity->save();

            if ($activity->lead_id) {
                CrmLead::withoutGlobalScopes()
                    ->whereKey($activity->lead_id)
                    ->update(['last_contact_at' => now()]);
                $this->syncLeadNextActivity((int) $activity->lead_id);
            }

            CrmAudit::log('activity_completed', 'crm_activity', $activity->id, $before, CrmAudit::snapshot($activity), $actor->id, $activity->company_id);

            return $activity->fresh(['lead', 'partner', 'activityType', 'user', 'completedBy']);
        });
    }

    public function reschedule(CrmActivity $activity, string $newDueAt, User $actor, ?string $reason = null): CrmActivity
    {
        return DB::transaction(function () use ($activity, $newDueAt, $actor, $reason): CrmActivity {
            $before = CrmAudit::snapshot($activity);
            $activity->rescheduled_from = $activity->due_at ?? $activity->scheduled_start;
            $activity->due_at = $newDueAt;
            $activity->scheduled_start = $newDueAt;
            $activity->status = 'planned';
            if ($reason) {
                $activity->description = trim(($activity->description ? $activity->description."\n" : '')."Rescheduled: {$reason}");
            }
            $activity->save();

            if ($activity->lead_id) {
                $this->syncLeadNextActivity((int) $activity->lead_id);
            }

            CrmAudit::log('activity_rescheduled', 'crm_activity', $activity->id, $before, CrmAudit::snapshot($activity), $actor->id, $activity->company_id);

            return $activity->fresh(['lead', 'partner', 'activityType', 'user']);
        });
    }

    public function syncLeadNextActivity(int $leadId): void
    {
        $nextDue = CrmActivity::withoutGlobalScopes()
            ->where('lead_id', $leadId)
            ->where('status', 'planned')
            ->whereNotNull('due_at')
            ->orderBy('due_at')
            ->value('due_at');

        CrmLead::withoutGlobalScopes()
            ->whereKey($leadId)
            ->update(['next_activity_at' => $nextDue]);
    }
}
