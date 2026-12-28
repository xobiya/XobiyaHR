<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CrmActivity;
use App\Models\CrmLead;
use App\Models\CrmStage;
use App\Models\Hr\HrNotification;
use App\Services\Crm\CrmAudit;
use Illuminate\Console\Command;

/**
 * Emits in-app reminders for due/overdue activities, closing-date alerts, and
 * stale ("rotting") opportunities. Idempotent per day per entity.
 */
class CrmSendReminders extends Command
{
    protected $signature = 'crm:send-reminders {--company= : Limit to a single company ID}';

    protected $description = 'Send CRM in-app reminders for due activities, upcoming closing dates and rotting opportunities';

    public function handle(): int
    {
        $companies = $this->option('company')
            ? Company::whereKey((int) $this->option('company'))->get()
            : Company::where('is_active', true)->get();

        $total = 0;
        foreach ($companies as $company) {
            $cid = (int) $company->id;
            $total += $this->activityReminders($cid);
            $total += $this->closingDateReminders($cid);
            $total += $this->rottingOpportunityReminders($cid);
        }

        $this->info("CRM reminders sent: {$total}");

        return self::SUCCESS;
    }

    private function notifyOnce(
        int $companyId,
        ?int $userId,
        string $title,
        string $body,
        string $entityType,
        int $entityId
    ): bool {
        if (! $userId) {
            return false;
        }
        $exists = HrNotification::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->where('title', $title)
            ->whereDate('created_at', today())
            ->exists();
        if ($exists) {
            return false;
        }
        CrmAudit::notify($companyId, $userId, $title, $body, 'warning', $entityType, $entityId);

        return true;
    }

    private function activityReminders(int $companyId): int
    {
        $sent = 0;
        $activities = CrmActivity::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', 'planned')
            ->whereNotNull('user_id')
            ->where(function ($q) {
                $q->whereNotNull('due_at')->where('due_at', '<=', now())
                  ->orWhere(function ($sub) {
                      $sub->whereNotNull('reminder_at')->where('reminder_at', '<=', now());
                  });
            })
            ->get();

        foreach ($activities as $activity) {
            $isOverdue = $activity->due_at && $activity->due_at->lt(now());
            $title = $isOverdue ? 'Overdue CRM activity' : 'CRM activity due';
            if ($this->notifyOnce(
                $companyId,
                (int) $activity->user_id,
                $title,
                "[{$activity->activity_type}] {$activity->summary}",
                'crm_activity',
                (int) $activity->id
            )) {
                $sent++;
            }
        }

        return $sent;
    }

    private function closingDateReminders(int $companyId): int
    {
        $sent = 0;
        $opportunities = CrmLead::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('type', 'opportunity')
            ->where('active', true)
            ->where('won_status', 'pending')
            ->whereNotNull('user_id')
            ->whereNotNull('date_deadline')
            ->whereBetween('date_deadline', [today(), today()->addDays(3)])
            ->get();

        foreach ($opportunities as $lead) {
            if ($this->notifyOnce(
                $companyId,
                (int) $lead->user_id,
                'Opportunity closing soon',
                "{$lead->name} ({$lead->reference}) expected to close on {$lead->date_deadline}.",
                'crm_lead',
                (int) $lead->id
            )) {
                $sent++;
            }
        }

        return $sent;
    }

    private function rottingOpportunityReminders(int $companyId): int
    {
        $thresholds = CrmStage::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('rotting_threshold_days', '>', 0)
            ->pluck('rotting_threshold_days', 'id');
        if ($thresholds->isEmpty()) {
            return 0;
        }

        $sent = 0;
        $opportunities = CrmLead::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('type', 'opportunity')
            ->where('active', true)
            ->where('won_status', 'pending')
            ->whereNotNull('user_id')
            ->whereIn('stage_id', $thresholds->keys())
            ->get();

        foreach ($opportunities as $lead) {
            $limit = (int) $thresholds[$lead->stage_id];
            $lastUpdate = $lead->date_last_stage_update ?? $lead->updated_at;
            if ($lastUpdate && $lastUpdate->lt(now()->subDays($limit))) {
                if ($this->notifyOnce(
                    $companyId,
                    (int) $lead->user_id,
                    'Stale opportunity alert',
                    "{$lead->name} has been in its stage for more than {$limit} days.",
                    'crm_lead',
                    (int) $lead->id
                )) {
                    $sent++;
                }
            }
        }

        return $sent;
    }
}
