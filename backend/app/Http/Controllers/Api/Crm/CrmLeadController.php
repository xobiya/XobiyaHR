<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Models\CrmLead;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmAssignmentService;
use App\Services\Crm\CrmAudit;
use App\Services\Crm\CrmConversionService;
use App\Services\Crm\CrmLeadService;
use App\Services\Crm\CrmPipelineService;
use Illuminate\Http\Request;

class CrmLeadController extends ApiController
{
    public function __construct(
        private readonly CrmLeadService $leadService,
        private readonly CrmAssignmentService $assignmentService,
        private readonly CrmConversionService $conversionService,
        private readonly CrmPipelineService $pipelineService
    ) {
    }

    public function index(Request $request)
    {
        $user = $request->user();

        $query = CrmAccess::scopeLeadQuery(
            CrmLead::with(['company', 'user', 'team', 'stage', 'partner', 'lostReason', 'utmSource', 'utmCampaign', 'tags']),
            $user
        );

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('stage_id')) {
            $query->where('stage_id', (int) $request->input('stage_id'));
        }
        if ($request->filled('team_id')) {
            $query->where('team_id', (int) $request->input('team_id'));
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }
        if ($request->filled('won_status')) {
            $query->where('won_status', $request->input('won_status'));
        }
        if ($request->filled('active')) {
            $query->where('active', filter_var($request->input('active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('reference', 'like', "%{$search}%")
                    ->orWhere('partner_name', 'like', "%{$search}%")
                    ->orWhere('contact_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $allowedSorts = ['created_at', 'updated_at', 'expected_revenue', 'weighted_revenue', 'probability', 'name', 'date_deadline'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true) ? $request->input('sort_by') : 'created_at';
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $perPage = min(100, max(1, (int) $request->input('per_page', 20)));

        return $this->success($query->orderBy($sortBy, $sortDir)->paginate($perPage));
    }

    public function show(Request $request, CrmLead $lead)
    {
        if (! CrmAccess::canAccessLead($request->user(), $lead)) {
            return $this->error('Unauthorized', 403);
        }

        return $this->success($lead->load([
            'company', 'user', 'team', 'stage', 'partner', 'lostReason', 'recurringPlan',
            'utmSource', 'utmMedium', 'utmCampaign', 'tags', 'activities.user',
            'notes.author', 'attachments', 'stageHistories.toStage', 'stageHistories.changedBy',
            'assignmentHistories.toUser', 'conversion', 'quotationLinks',
        ]));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'company_id' => 'nullable|exists:companies,id',
            'user_id' => 'nullable|exists:users,id',
            'team_id' => 'nullable|exists:crm_teams,id',
            'partner_id' => 'nullable|exists:res_partners,id',
            'partner_name' => 'nullable|string|max:200',
            'industry' => 'nullable|string|max:100',
            'currency_code' => 'nullable|string|max:10',
            'name' => 'required|string|max:200',
            'type' => 'nullable|in:lead,opportunity',
            'status' => 'nullable|in:new,qualified,converted,lost',
            'stage_id' => 'nullable|exists:crm_stages,id',
            'expected_revenue' => 'nullable|numeric|min:0',
            'recurring_revenue' => 'nullable|numeric|min:0',
            'recurring_plan_id' => 'nullable|exists:crm_recurring_plans,id',
            'probability' => 'nullable|numeric|min:0|max:100',
            'probability_manual' => 'boolean',
            'priority' => 'nullable|in:0,1,2,3,low,normal,high,urgent',
            'source' => 'nullable|string|max:100',
            'medium' => 'nullable|string|max:100',
            'campaign' => 'nullable|string|max:100',
            'source_id' => 'nullable|exists:crm_sources,id',
            'medium_id' => 'nullable|exists:crm_mediums,id',
            'campaign_id' => 'nullable|exists:crm_campaigns,id',
            'referrer' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:200',
            'phone_state' => 'nullable|in:normal,warning,invalid',
            'email_state' => 'nullable|in:normal,warning,invalid',
            'description' => 'nullable|string',
            'contact_name' => 'nullable|string|max:150',
            'function' => 'nullable|string|max:100',
            'website' => 'nullable|string|max:200',
            'address_line1' => 'nullable|string|max:300',
            'city' => 'nullable|string|max:100',
            'state_region' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'date_deadline' => 'nullable|date',
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => 'exists:crm_tags,id',
        ]);

        $lead = $this->leadService->create($validated, $user);

        if ($request->boolean('auto_assign', false) && ! $lead->user_id) {
            $assigned = $this->assignmentService->autoAssign($lead, $user);
            if ($assigned) {
                $lead = $assigned;
            }
        }

        return $this->success($lead, 'Lead created', 201);
    }

    public function update(Request $request, CrmLead $lead)
    {
        $user = $request->user();
        if (! CrmAccess::canAccessLead($user, $lead, true)) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'team_id' => 'nullable|exists:crm_teams,id',
            'partner_id' => 'nullable|exists:res_partners,id',
            'partner_name' => 'nullable|string|max:200',
            'industry' => 'nullable|string|max:100',
            'currency_code' => 'nullable|string|max:10',
            'name' => 'sometimes|string|max:200',
            'status' => 'sometimes|in:new,qualified,converted,lost',
            'stage_id' => 'nullable|exists:crm_stages,id',
            'expected_revenue' => 'nullable|numeric|min:0',
            'recurring_revenue' => 'nullable|numeric|min:0',
            'recurring_plan_id' => 'nullable|exists:crm_recurring_plans,id',
            'probability' => 'nullable|numeric|min:0|max:100',
            'probability_manual' => 'boolean',
            'priority' => 'nullable|string|max:20',
            'source' => 'nullable|string|max:100',
            'medium' => 'nullable|string|max:100',
            'campaign' => 'nullable|string|max:100',
            'source_id' => 'nullable|exists:crm_sources,id',
            'medium_id' => 'nullable|exists:crm_mediums,id',
            'campaign_id' => 'nullable|exists:crm_campaigns,id',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:200',
            'phone_state' => 'nullable|in:normal,warning,invalid',
            'email_state' => 'nullable|in:normal,warning,invalid',
            'description' => 'nullable|string',
            'contact_name' => 'nullable|string|max:150',
            'function' => 'nullable|string|max:100',
            'website' => 'nullable|string|max:200',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'date_deadline' => 'nullable|date',
            'active' => 'sometimes|boolean',
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => 'exists:crm_tags,id',
        ]);

        return $this->success($this->leadService->update($lead, $validated, $user));
    }

    public function destroy(Request $request, CrmLead $lead)
    {
        $user = $request->user();
        if (! CrmAccess::canAccessLead($user, $lead, true)) {
            return $this->error('Unauthorized', 403);
        }

        $before = CrmAudit::snapshot($lead);
        $lead->delete();
        CrmAudit::log('lead_deleted', 'crm_lead', $lead->id, $before, null, $user->id, $lead->company_id);

        return $this->success(['deleted' => true]);
    }

    public function assign(Request $request, CrmLead $lead)
    {
        $user = $request->user();
        if (! CrmAccess::canAccessLead($user, $lead, true)) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'team_id' => 'nullable|exists:crm_teams,id',
            'auto' => 'boolean',
            'note' => 'nullable|string|max:255',
        ]);

        if (! empty($validated['auto'])) {
            $assigned = $this->assignmentService->autoAssign($lead, $user);

            return $assigned
                ? $this->success($assigned)
                : $this->error('No eligible team member available for auto-assignment.', 422);
        }

        return $this->success(
            $this->assignmentService->assign(
                $lead,
                $validated['user_id'] ?? null,
                $validated['team_id'] ?? null,
                $user,
                'manual',
                $validated['note'] ?? null
            )
        );
    }

    public function convert(Request $request, CrmLead $lead)
    {
        $user = $request->user();
        if (! CrmAccess::canAccessLead($user, $lead, true)) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'partner_id' => 'nullable|exists:res_partners,id',
            'partner_name' => 'nullable|string|max:200',
            'contact_name' => 'nullable|string|max:150',
            'team_id' => 'nullable|exists:crm_teams,id',
            'user_id' => 'nullable|exists:users,id',
            'stage_id' => 'nullable|exists:crm_stages,id',
            'expected_revenue' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
        ]);

        return $this->success($this->conversionService->convert($lead, $validated, $user));
    }

    public function markWon(Request $request, CrmLead $lead)
    {
        $user = $request->user();
        if (! CrmAccess::canAccessLead($user, $lead, true)) {
            return $this->error('Unauthorized', 403);
        }

        return $this->success($this->pipelineService->markWon($lead, $user, $request->input('reason')));
    }

    public function markLost(Request $request, CrmLead $lead)
    {
        $user = $request->user();
        if (! CrmAccess::canAccessLead($user, $lead, true)) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'lost_reason_id' => 'required|exists:crm_lost_reasons,id',
            'feedback' => 'nullable|string|max:1000',
        ]);

        return $this->success(
            $this->pipelineService->markLost($lead, (int) $validated['lost_reason_id'], $user, $validated['feedback'] ?? null)
        );
    }

    public function restore(Request $request, CrmLead $lead)
    {
        $user = $request->user();
        if (! CrmAccess::canAccessLead($user, $lead, true)) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'stage_id' => 'nullable|exists:crm_stages,id',
            'reason' => 'nullable|string|max:255',
        ]);

        return $this->success(
            $this->pipelineService->reopen($lead, $user, $validated['stage_id'] ?? null, $validated['reason'] ?? null)
        );
    }

    public function checkDuplicates(Request $request)
    {
        $user = $request->user();
        $dups = $this->leadService->findDuplicates(
            (int) $user->company_id,
            $request->input('email'),
            $request->input('phone'),
            $request->input('partner_name'),
            $request->filled('exclude_id') ? (int) $request->input('exclude_id') : null
        );

        return $this->success($dups);
    }

    public function bulkAction(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'action' => 'required|in:assign,archive,restore,mark_lost',
            'lead_ids' => 'required|array|min:1',
            'lead_ids.*' => 'integer|exists:crm_leads,id',
            'user_id' => 'nullable|exists:users,id',
            'team_id' => 'nullable|exists:crm_teams,id',
            'lost_reason_id' => 'nullable|exists:crm_lost_reasons,id',
        ]);

        if ($validated['action'] === 'assign') {
            if (! CrmAccess::can($user, 'crm.lead.assign')) {
                return $this->error('Forbidden: missing crm.lead.assign permission.', 403);
            }
            $count = $this->assignmentService->bulkAssign(
                $validated['lead_ids'],
                $validated['user_id'] ?? null,
                $validated['team_id'] ?? null,
                $user
            );

            return $this->success(['updated' => $count]);
        }

        $leads = CrmAccess::scopeLeadQuery(CrmLead::query(), $user)
            ->whereIn('id', $validated['lead_ids'])
            ->get();

        $updated = 0;
        foreach ($leads as $lead) {
            if ($validated['action'] === 'archive') {
                $lead->update(['active' => false, 'archived_at' => now(), 'updated_by' => $user->id]);
                $updated++;
            } elseif ($validated['action'] === 'restore') {
                if (! CrmAccess::can($user, 'crm.reopen')) {
                    return $this->error('Forbidden: missing crm.reopen permission.', 403);
                }
                $this->pipelineService->reopen($lead, $user);
                $updated++;
            } elseif ($validated['action'] === 'mark_lost' && ! empty($validated['lost_reason_id'])) {
                $this->pipelineService->markLost($lead, (int) $validated['lost_reason_id'], $user);
                $updated++;
            }
        }

        return $this->success(['updated' => $updated]);
    }

    public function importCsv(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:5120']);
        $result = $this->leadService->importCsv($request->file('file'), $request->user());

        return $this->success($result);
    }

    public function exportCsv(Request $request)
    {
        $user = $request->user();
        $leads = CrmAccess::scopeLeadQuery(CrmLead::with(['stage', 'user', 'team']), $user)
            ->orderByDesc('id')
            ->limit(2000)
            ->get();

        $headers = ['Reference', 'Name', 'Type', 'Status', 'Stage', 'Company', 'Email', 'Phone', 'Expected Revenue', 'Probability', 'Weighted Revenue', 'Salesperson', 'Team'];
        $rows = [$headers];
        foreach ($leads as $lead) {
            $rows[] = [
                $lead->reference,
                $lead->name,
                $lead->type,
                $lead->status,
                $lead->stage?->name,
                $lead->partner_name,
                $lead->email,
                $lead->phone,
                $lead->expected_revenue,
                $lead->probability,
                $lead->weighted_revenue,
                $lead->user?->name,
                $lead->team?->name,
            ];
        }

        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $r) {
            fputcsv($stream, $r);
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="crm-leads-export.csv"',
        ]);
    }
}
