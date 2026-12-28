<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Models\CrmLead;
use App\Services\Crm\CrmAccess;
use App\Services\Crm\CrmPipelineService;
use Illuminate\Http\Request;

class CrmOpportunityController extends ApiController
{
    public function __construct(private readonly CrmPipelineService $pipelineService)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = CrmAccess::scopeLeadQuery(
            CrmLead::with(['user', 'team', 'stage', 'partner', 'lostReason', 'quotationLinks']),
            $user
        )->where('type', 'opportunity');

        if ($request->filled('stage_id')) {
            $query->where('stage_id', (int) $request->input('stage_id'));
        }
        if ($request->filled('won_status')) {
            $query->where('won_status', $request->input('won_status'));
        }
        if ($request->filled('team_id')) {
            $query->where('team_id', (int) $request->input('team_id'));
        }
        if ($request->filled('search')) {
            $s = $request->input('search');
            $query->where(function ($q) use ($s): void {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('reference', 'like', "%{$s}%")
                    ->orWhere('partner_name', 'like', "%{$s}%");
            });
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 25)));

        return $this->success($query->orderByDesc('updated_at')->paginate($perPage));
    }

    public function moveStage(Request $request, CrmLead $opportunity)
    {
        $user = $request->user();
        if (! CrmAccess::canAccessLead($user, $opportunity, true)) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'stage_id' => 'required|exists:crm_stages,id',
            'reason' => 'nullable|string|max:255',
        ]);

        return $this->success(
            $this->pipelineService->moveToStage($opportunity, (int) $validated['stage_id'], $user, $validated['reason'] ?? null)
        );
    }

    public function linkQuotation(Request $request, CrmLead $opportunity)
    {
        $user = $request->user();
        if (! CrmAccess::canAccessLead($user, $opportunity, true)) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'quotation_number' => 'required|string|max:80',
            'sales_order_id' => 'nullable|integer',
            'partner_id' => 'nullable|exists:res_partners,id',
            'amount' => 'nullable|numeric|min:0',
            'status' => 'nullable|in:draft,sent,confirmed,cancelled',
        ]);

        $link = $this->pipelineService->linkQuotation($opportunity, $validated, $user);

        return $this->success($link, 'Quotation linked', 201);
    }

    /** Create a real Sales quotation for a won opportunity and link it back. */
    public function createQuotation(Request $request, CrmLead $opportunity)
    {
        $user = $request->user();
        if (! CrmAccess::canAccessLead($user, $opportunity, true)) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'amount' => 'nullable|numeric|min:0',
            'tax' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'due_date' => 'nullable|date',
            'contact_id' => 'nullable|exists:contacts,id',
        ]);

        $link = $this->pipelineService->createSalesQuotation($opportunity, $validated, $user);

        return $this->success($link, 'Sales quotation created', 201);
    }
}
