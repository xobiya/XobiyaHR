<?php

namespace App\Services\Crm;

use App\Models\CrmAssignmentHistory;
use App\Models\CrmAssignmentRule;
use App\Models\CrmLead;
use App\Models\CrmTeamMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Handles manual, bulk, and rule-based round-robin/least-loaded lead assignment
 * and writes immutable assignment history records.
 */
class CrmAssignmentService
{
    public function assign(
        CrmLead $lead,
        ?int $toUserId,
        ?int $toTeamId,
        User $actor,
        string $assignmentType = 'manual',
        ?string $note = null
    ): CrmLead {
        return DB::transaction(function () use ($lead, $toUserId, $toTeamId, $actor, $assignmentType, $note): CrmLead {
            $fromUserId = $lead->user_id;
            $fromTeamId = $lead->team_id;

            $lead->user_id = $toUserId;
            if ($toTeamId !== null) {
                $lead->team_id = $toTeamId;
            }
            $lead->updated_by = $actor->id;
            $lead->save();

            CrmAssignmentHistory::withoutGlobalScopes()->create([
                'company_id' => $lead->company_id,
                'lead_id' => $lead->id,
                'from_user_id' => $fromUserId,
                'to_user_id' => $toUserId,
                'from_team_id' => $fromTeamId,
                'to_team_id' => $lead->team_id,
                'assigned_by' => $actor->id,
                'assignment_type' => $assignmentType,
                'note' => $note,
                'occurred_at' => now(),
            ]);

            CrmAudit::log(
                'lead_assigned',
                'crm_lead',
                $lead->id,
                ['user_id' => $fromUserId, 'team_id' => $fromTeamId],
                ['user_id' => $toUserId, 'team_id' => $lead->team_id, 'assignment_type' => $assignmentType],
                $actor->id,
                $lead->company_id
            );

            if ($toUserId && $toUserId !== $actor->id) {
                CrmAudit::notify(
                    (int) $lead->company_id,
                    $toUserId,
                    'Lead Assigned',
                    "You were assigned to {$lead->name} ({$lead->reference}).",
                    'info',
                    'crm_lead',
                    $lead->id
                );
            }

            return $lead->fresh(['user', 'team', 'stage']);
        });
    }

    public function bulkAssign(array $leadIds, ?int $toUserId, ?int $toTeamId, User $actor, ?string $note = null): int
    {
        $leads = CrmAccess::scopeLeadQuery(CrmLead::query(), $actor)
            ->whereIn('id', $leadIds)
            ->get();

        $count = 0;
        foreach ($leads as $lead) {
            $this->assign($lead, $toUserId, $toTeamId, $actor, 'bulk', $note);
            $count++;
        }

        return $count;
    }

    /**
     * Pick the next eligible salesperson for a lead based on active assignment rules
     * and member quotas.
     */
    public function autoAssign(CrmLead $lead, User $actor): ?CrmLead
    {
        $companyId = (int) $lead->company_id;

        $rule = CrmAssignmentRule::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->when($lead->team_id, fn ($q) => $q->where(fn ($sub) => $sub->where('team_id', $lead->team_id)->orWhereNull('team_id')))
            ->orderBy('priority')
            ->first();

        $teamId = $lead->team_id ?? $rule?->team_id;
        if (! $teamId) {
            return null;
        }

        $members = CrmTeamMember::query()
            ->where('team_id', $teamId)
            ->where('active', true)
            ->where(function ($q): void {
                $q->whereNull('assignment_optout')->orWhere('assignment_optout', false);
            })
            ->get();

        if ($members->isEmpty()) {
            return null;
        }

        $openCounts = CrmLead::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->whereIn('user_id', $members->pluck('user_id'))
            ->selectRaw('user_id, COUNT(*) as cnt')
            ->groupBy('user_id')
            ->pluck('cnt', 'user_id');

        $eligible = $members->filter(function (CrmTeamMember $member) use ($openCounts, $rule): bool {
            $max = $member->assignment_max ?: ($rule?->max_leads_per_user ?: 0);
            if ($max <= 0) {
                return true;
            }

            return (int) ($openCounts[$member->user_id] ?? 0) < $max;
        });

        if ($eligible->isEmpty()) {
            return null;
        }

        $chosen = $eligible->sortBy(fn (CrmTeamMember $m) => (int) ($openCounts[$m->user_id] ?? 0))->first();
        if (! $chosen) {
            return null;
        }

        return $this->assign($lead, (int) $chosen->user_id, (int) $teamId, $actor, 'auto', $rule?->name ?? 'Auto-assignment');
    }

    /** Batch auto-assign unassigned active leads/events for a company (used by the scheduler). */
    public function runAutoAssignmentForCompany(int $companyId, User $actor): int
    {
        $leads = CrmLead::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->whereNull('user_id')
            ->where('status', '!=', 'lost')
            ->orderBy('id')
            ->get();

        $assigned = 0;
        foreach ($leads as $lead) {
            if ($this->autoAssign($lead, $actor)) {
                $assigned++;
            }
        }

        return $assigned;
    }
}
