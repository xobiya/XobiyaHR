<?php

namespace App\Services\Crm;

use App\Models\CrmLead;
use App\Models\CrmLostReason;
use App\Models\CrmQuotationLink;
use App\Models\CrmStage;
use App\Models\CrmStageHistory;
use App\Models\CrmStageTeam;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enforces pipeline stage transitions, team stage restrictions, won/lost/reopen
 * semantics, and quotation linking.
 */
class CrmPipelineService
{
    public function __construct(private readonly CrmLeadService $leadService)
    {
    }

    public function isStageAllowedForTeam(CrmStage $stage, ?int $teamId): bool
    {
        $restrictedTeams = CrmStageTeam::query()
            ->where('stage_id', $stage->id)
            ->pluck('team_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($restrictedTeams === []) {
            return true;
        }

        return $teamId !== null && in_array($teamId, $restrictedTeams, true);
    }

    public function moveToStage(CrmLead $lead, int $stageId, User $actor, ?string $reason = null): CrmLead
    {
        if (! $lead->active || $lead->status === 'lost' || $lead->won_status === 'lost') {
            throw ValidationException::withMessages([
                'stage_id' => ['Cannot move a lost or archived opportunity. Reopen it first.'],
            ]);
        }

        $stage = CrmStage::withoutGlobalScopes()
            ->where('company_id', $lead->company_id)
            ->where('active', true)
            ->findOrFail($stageId);

        if (! $this->isStageAllowedForTeam($stage, $lead->team_id ? (int) $lead->team_id : null)) {
            throw ValidationException::withMessages([
                'stage_id' => ['Selected stage is not allowed for the assigned sales team.'],
            ]);
        }

        return DB::transaction(function () use ($lead, $stage, $actor, $reason): CrmLead {
            $before = CrmAudit::snapshot($lead);
            $fromStageId = $lead->stage_id;
            $fromProb = (float) ($lead->probability ?? 0);

            $lead->stage_id = $stage->id;
            $lead->probability_manual = false;
            $lead->probability = (float) $stage->probability;
            $lead->date_last_stage_update = now();
            $lead->updated_by = $actor->id;

            if ($stage->is_won) {
                $lead->won_status = 'won';
                $lead->status = 'converted';
                $lead->probability = 100;
                $lead->date_closed = $lead->date_closed ?? now();
            }

            $this->leadService->recalculate($lead, $stage);
            $lead->save();

            CrmStageHistory::withoutGlobalScopes()->create([
                'company_id' => $lead->company_id,
                'lead_id' => $lead->id,
                'from_stage_id' => $fromStageId,
                'to_stage_id' => $stage->id,
                'from_probability' => $fromProb,
                'to_probability' => (float) $lead->probability,
                'changed_by' => $actor->id,
                'reason' => $reason,
                'occurred_at' => now(),
            ]);

            CrmAudit::log('stage_changed', 'crm_lead', $lead->id, $before, CrmAudit::snapshot($lead), $actor->id, $lead->company_id);

            if ($stage->is_won && $lead->user_id) {
                CrmAudit::notify(
                    (int) $lead->company_id,
                    (int) $lead->user_id,
                    'Opportunity Won',
                    "{$lead->name} ({$lead->reference}) moved to Won stage.",
                    'success',
                    'crm_lead',
                    $lead->id
                );
            }

            return $lead->fresh(['stage', 'user', 'team', 'partner']);
        });
    }

    public function markWon(CrmLead $lead, User $actor, ?string $reason = null): CrmLead
    {
        if (! $lead->active && $lead->status === 'lost') {
            throw ValidationException::withMessages([
                'status' => ['Cannot mark a lost opportunity as won without reopening it first.'],
            ]);
        }

        $wonStage = CrmStage::withoutGlobalScopes()
            ->where('company_id', $lead->company_id)
            ->where('is_won', true)
            ->where('active', true)
            ->orderBy('sequence')
            ->first();

        if ($wonStage) {
            return $this->moveToStage($lead, (int) $wonStage->id, $actor, $reason ?? 'Marked as won');
        }

        return DB::transaction(function () use ($lead, $actor, $reason): CrmLead {
            $before = CrmAudit::snapshot($lead);
            $fromProb = (float) ($lead->probability ?? 0);

            $lead->won_status = 'won';
            $lead->status = 'converted';
            $lead->probability_manual = false;
            $lead->probability = 100;
            $lead->date_closed = now();
            $lead->date_last_stage_update = now();
            $lead->updated_by = $actor->id;
            $this->leadService->recalculate($lead);
            $lead->save();

            CrmStageHistory::withoutGlobalScopes()->create([
                'company_id' => $lead->company_id,
                'lead_id' => $lead->id,
                'from_stage_id' => $lead->stage_id,
                'to_stage_id' => $lead->stage_id,
                'from_probability' => $fromProb,
                'to_probability' => 100,
                'changed_by' => $actor->id,
                'reason' => $reason ?? 'Marked as won',
                'occurred_at' => now(),
            ]);

            CrmAudit::log('opportunity_won', 'crm_lead', $lead->id, $before, CrmAudit::snapshot($lead), $actor->id, $lead->company_id);

            return $lead->fresh(['stage', 'user', 'team', 'partner']);
        });
    }

    public function markLost(CrmLead $lead, int $lostReasonId, User $actor, ?string $feedback = null): CrmLead
    {
        CrmLostReason::withoutGlobalScopes()
            ->where('company_id', $lead->company_id)
            ->findOrFail($lostReasonId);

        return DB::transaction(function () use ($lead, $lostReasonId, $actor, $feedback): CrmLead {
            $before = CrmAudit::snapshot($lead);
            $fromStageId = $lead->stage_id;
            $fromProb = (float) ($lead->probability ?? 0);

            $lostStage = CrmStage::withoutGlobalScopes()
                ->where('company_id', $lead->company_id)
                ->where('name', 'Lost')
                ->first();

            $lead->lost_reason_id = $lostReasonId;
            $lead->won_status = 'lost';
            $lead->status = 'lost';
            $lead->active = false;
            $lead->probability_manual = false;
            $lead->probability = 0;
            $lead->date_closed = now();
            $lead->archived_at = now();
            $lead->date_last_stage_update = now();
            if ($lostStage) {
                $lead->stage_id = $lostStage->id;
            }
            if ($feedback) {
                $lead->description = trim(($lead->description ? $lead->description."\n\n" : '')."Lost feedback: {$feedback}");
            }
            $lead->updated_by = $actor->id;
            $this->leadService->recalculate($lead);
            $lead->save();

            CrmStageHistory::withoutGlobalScopes()->create([
                'company_id' => $lead->company_id,
                'lead_id' => $lead->id,
                'from_stage_id' => $fromStageId,
                'to_stage_id' => $lead->stage_id,
                'from_probability' => $fromProb,
                'to_probability' => 0,
                'changed_by' => $actor->id,
                'reason' => $feedback ?? 'Marked as lost',
                'occurred_at' => now(),
            ]);

            CrmAudit::log('opportunity_lost', 'crm_lead', $lead->id, $before, CrmAudit::snapshot($lead), $actor->id, $lead->company_id);

            return $lead->fresh(['stage', 'lostReason', 'user', 'team', 'partner']);
        });
    }

    public function reopen(CrmLead $lead, User $actor, ?int $stageId = null, ?string $reason = null): CrmLead
    {
        return DB::transaction(function () use ($lead, $actor, $stageId, $reason): CrmLead {
            $before = CrmAudit::snapshot($lead);
            $fromStageId = $lead->stage_id;
            $fromProb = (float) ($lead->probability ?? 0);

            $targetStage = $stageId
                ? CrmStage::withoutGlobalScopes()->where('company_id', $lead->company_id)->findOrFail($stageId)
                : CrmStage::withoutGlobalScopes()
                    ->where('company_id', $lead->company_id)
                    ->where('active', true)
                    ->where('is_won', false)
                    ->where('name', '!=', 'Lost')
                    ->orderBy('sequence')
                    ->first();

            $lead->active = true;
            $lead->archived_at = null;
            $lead->won_status = 'pending';
            $lead->status = $lead->type === 'opportunity' ? 'qualified' : 'new';
            $lead->lost_reason_id = null;
            $lead->date_closed = null;
            $lead->date_last_stage_update = now();
            $lead->updated_by = $actor->id;

            if ($targetStage) {
                $lead->stage_id = $targetStage->id;
                $lead->probability_manual = false;
                $lead->probability = (float) $targetStage->probability;
            }

            $this->leadService->recalculate($lead, $targetStage);
            $lead->save();

            CrmStageHistory::withoutGlobalScopes()->create([
                'company_id' => $lead->company_id,
                'lead_id' => $lead->id,
                'from_stage_id' => $fromStageId,
                'to_stage_id' => $lead->stage_id,
                'from_probability' => $fromProb,
                'to_probability' => (float) $lead->probability,
                'changed_by' => $actor->id,
                'reason' => $reason ?? 'Reopened',
                'occurred_at' => now(),
            ]);

            CrmAudit::log('opportunity_reopened', 'crm_lead', $lead->id, $before, CrmAudit::snapshot($lead), $actor->id, $lead->company_id);

            return $lead->fresh(['stage', 'user', 'team', 'partner']);
        });
    }

    public function linkQuotation(CrmLead $opportunity, array $data, User $actor): CrmQuotationLink
    {
        $link = CrmQuotationLink::withoutGlobalScopes()->updateOrCreate(
            [
                'company_id' => $opportunity->company_id,
                'opportunity_id' => $opportunity->id,
                'quotation_number' => $data['quotation_number'],
            ],
            [
                'partner_id' => $data['partner_id'] ?? $opportunity->partner_id,
                'sales_order_id' => $data['sales_order_id'] ?? null,
                'amount' => $data['amount'] ?? $opportunity->expected_revenue ?? 0,
                'status' => $data['status'] ?? 'draft',
                'linked_by' => $actor->id,
                'linked_at' => now(),
            ]
        );

        CrmAudit::log('quotation_linked', 'crm_quotation_link', $link->id, null, CrmAudit::snapshot($link), $actor->id, $opportunity->company_id);

        return $link;
    }

    /**
     * Create a real Sales quotation in the legacy sales table for a won
     * opportunity and record the linkage in crm_quotation_links.
     */
    public function createSalesQuotation(CrmLead $opportunity, array $data, User $actor): CrmQuotationLink
    {
        if ($opportunity->won_status !== 'won') {
            throw ValidationException::withMessages([
                'opportunity' => ['Only won opportunities can generate a sales quotation.'],
            ]);
        }

        return DB::transaction(function () use ($opportunity, $data, $actor): CrmQuotationLink {
            $amount = (float) ($data['amount'] ?? $opportunity->expected_revenue ?? 0);
            $partner = $opportunity->partner;
            $contactId = $partner ? CrmPartnerService::syncLegacyContact($partner) : null;
            if (! $contactId && ! empty($data['contact_id'])) {
                $contactId = (int) $data['contact_id'];
            }

            $year = now()->format('Y');
            $prefix = "QT-{$year}-";
            $last = DB::table('sales')->where('order_number', 'like', $prefix.'%')->orderByDesc('id')->value('order_number');
            $seq = 1;
            if ($last && preg_match('/(\d+)$/', (string) $last, $m)) {
                $seq = (int) $m[1] + 1;
            }
            $orderNumber = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

            $salesId = DB::table('sales')->insertGetId([
                'order_number' => $orderNumber,
                'contact_id' => $contactId,
                'date' => now()->toDateString(),
                'due_date' => $data['due_date'] ?? null,
                'subtotal' => $amount,
                'tax' => (float) ($data['tax'] ?? 0),
                'discount' => (float) ($data['discount'] ?? 0),
                'total' => $amount + (float) ($data['tax'] ?? 0) - (float) ($data['discount'] ?? 0),
                'payment_status' => 'pending',
                'notes' => "CRM quotation from {$opportunity->reference}",
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $link = CrmQuotationLink::withoutGlobalScopes()->updateOrCreate(
                [
                    'company_id' => $opportunity->company_id,
                    'opportunity_id' => $opportunity->id,
                    'quotation_number' => $orderNumber,
                ],
                [
                    'partner_id' => $opportunity->partner_id,
                    'sales_order_id' => $salesId,
                    'amount' => $amount,
                    'status' => 'draft',
                    'linked_by' => $actor->id,
                    'linked_at' => now(),
                ]
            );

            CrmAudit::log('sales_quotation_created', 'crm_quotation_link', $link->id, null, CrmAudit::snapshot($link), $actor->id, $opportunity->company_id);
            CrmAudit::notify((int) $opportunity->company_id, $opportunity->user_id, 'Quotation created', "{$orderNumber} generated for {$opportunity->name}.", 'info', 'crm_lead', $opportunity->id);

            return $link->load(['opportunity', 'partner']);
        });
    }
}
