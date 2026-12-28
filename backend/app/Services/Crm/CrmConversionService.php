<?php

namespace App\Services\Crm;

use App\Models\CrmAssignmentHistory;
use App\Models\CrmLead;
use App\Models\CrmLeadConversion;
use App\Models\CrmStage;
use App\Models\CrmStageHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transactional, idempotent in-place conversion from lead to opportunity.
 * Preserves the lead ID, history, notes, activities and attachments, and
 * prevents duplicate opportunities under concurrent calls.
 */
class CrmConversionService
{
    public function __construct(
        private readonly CrmPartnerService $partnerService,
        private readonly CrmLeadService $leadService,
        private readonly CrmPipelineService $pipelineService
    ) {
    }

    /**
     * @return array{idempotent: bool, conversion: ?CrmLeadConversion, lead: CrmLead}
     */
    public function convert(CrmLead $lead, array $payload, User $actor): array
    {
        return DB::transaction(function () use ($lead, $payload, $actor): array {
            $locked = CrmLead::withoutGlobalScopes()
                ->where('company_id', $lead->company_id)
                ->whereKey($lead->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existingConversion = CrmLeadConversion::withoutGlobalScopes()
                ->where('source_lead_id', $locked->id)
                ->first();

            if ($locked->type === 'opportunity' || $existingConversion) {
                return [
                    'idempotent' => true,
                    'conversion' => $existingConversion,
                    'lead' => $locked->fresh(['company', 'user', 'team', 'stage', 'partner', 'conversion']),
                ];
            }

            if (! $locked->active || $locked->status === 'lost' || $locked->won_status === 'lost') {
                throw ValidationException::withMessages([
                    'lead' => ['Lost or archived leads cannot be converted until reopened.'],
                ]);
            }

            $before = CrmAudit::snapshot($locked);
            $fromUserId = $locked->user_id;
            $fromTeamId = $locked->team_id;
            $fromStageId = $locked->stage_id;
            $fromProb = (float) ($locked->probability ?? 0);

            $resolved = $this->partnerService->resolveOrCreateForLead($locked, $payload, $actor->id);
            $partner = $resolved['partner'];
            $contact = $resolved['contact'];

            $teamId = isset($payload['team_id']) ? (int) $payload['team_id'] : ($locked->team_id ? (int) $locked->team_id : null);
            $userId = isset($payload['user_id']) ? (int) $payload['user_id'] : ($locked->user_id ? (int) $locked->user_id : $actor->id);

            $targetStage = null;
            if (! empty($payload['stage_id'])) {
                $candidate = CrmStage::withoutGlobalScopes()
                    ->where('company_id', $locked->company_id)
                    ->where('active', true)
                    ->findOrFail((int) $payload['stage_id']);
                if ($this->pipelineService->isStageAllowedForTeam($candidate, $teamId)) {
                    $targetStage = $candidate;
                }
            }

            if (! $targetStage) {
                $stages = CrmStage::withoutGlobalScopes()
                    ->where('company_id', $locked->company_id)
                    ->where('active', true)
                    ->where('is_won', false)
                    ->where('name', '!=', 'Lost')
                    ->orderBy('sequence')
                    ->get();

                $targetStage = $stages->first(fn (CrmStage $s) => $this->pipelineService->isStageAllowedForTeam($s, $teamId))
                    ?? $stages->first();
            }

            $locked->type = 'opportunity';
            $locked->status = 'qualified';
            $locked->won_status = 'pending';
            $locked->date_conversion = now();
            $locked->date_last_stage_update = now();
            $locked->partner_id = $partner?->id;
            $locked->partner_name = $locked->partner_name ?: $partner?->name;
            $locked->team_id = $teamId;
            $locked->user_id = $userId;
            if (isset($payload['expected_revenue'])) {
                $locked->expected_revenue = (float) $payload['expected_revenue'];
            }
            if ($targetStage) {
                $locked->stage_id = $targetStage->id;
                $locked->probability_manual = false;
                $locked->probability = (float) $targetStage->probability;
            }
            $locked->updated_by = $actor->id;

            $this->leadService->recalculate($locked, $targetStage);
            $locked->save();

            $conversion = CrmLeadConversion::withoutGlobalScopes()->create([
                'company_id' => $locked->company_id,
                'source_lead_id' => $locked->id,
                'opportunity_id' => $locked->id,
                'partner_id' => $partner?->id,
                'contact_id' => $contact?->id,
                'from_user_id' => $fromUserId,
                'to_user_id' => $userId,
                'from_team_id' => $fromTeamId,
                'to_team_id' => $teamId,
                'converted_by' => $actor->id,
                'notes' => $payload['notes'] ?? null,
                'converted_at' => now(),
            ]);

            if ($targetStage) {
                CrmStageHistory::withoutGlobalScopes()->create([
                    'company_id' => $locked->company_id,
                    'lead_id' => $locked->id,
                    'from_stage_id' => $fromStageId,
                    'to_stage_id' => $targetStage->id,
                    'from_probability' => $fromProb,
                    'to_probability' => (float) $locked->probability,
                    'changed_by' => $actor->id,
                    'reason' => 'Lead converted to opportunity',
                    'occurred_at' => now(),
                ]);
            }

            if ((int) $fromUserId !== (int) $userId || (int) $fromTeamId !== (int) $teamId) {
                CrmAssignmentHistory::withoutGlobalScopes()->create([
                    'company_id' => $locked->company_id,
                    'lead_id' => $locked->id,
                    'from_user_id' => $fromUserId,
                    'to_user_id' => $userId,
                    'from_team_id' => $fromTeamId,
                    'to_team_id' => $teamId,
                    'assigned_by' => $actor->id,
                    'assignment_type' => 'conversion',
                    'note' => 'Assigned during lead conversion',
                    'occurred_at' => now(),
                ]);
            }

            CrmAudit::log('lead_converted', 'crm_lead', $locked->id, $before, CrmAudit::snapshot($locked), $actor->id, $locked->company_id);

            return [
                'idempotent' => false,
                'conversion' => $conversion,
                'lead' => $locked->fresh(['company', 'user', 'team', 'stage', 'partner', 'conversion']),
            ];
        });
    }
}
