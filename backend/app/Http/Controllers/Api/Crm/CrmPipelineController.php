<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Models\CrmLead;
use App\Models\CrmStage;
use App\Services\Crm\CrmAccess;
use Illuminate\Http\Request;

class CrmPipelineController extends ApiController
{
    public function index(Request $request)
    {
        $user = $request->user();
        $companyId = ($user->is_super_admin && $request->filled('company_id'))
            ? (int) $request->input('company_id')
            : (int) $user->company_id;

        $stages = CrmStage::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->with('teamRelations')
            ->orderBy('sequence')
            ->get();

        $leadQuery = CrmAccess::scopeLeadQuery(
            CrmLead::with(['user', 'team', 'partner', 'stage']),
            $user,
            $companyId
        )->where('type', 'opportunity');

        if ($request->filled('team_id')) {
            $leadQuery->where('team_id', (int) $request->input('team_id'));
        }
        if ($request->filled('user_id')) {
            $leadQuery->where('user_id', (int) $request->input('user_id'));
        }
        if (! $request->boolean('include_lost', false)) {
            $leadQuery->where(function ($q): void {
                $q->where('active', true)->orWhere('won_status', 'won');
            });
        }

        $opportunities = $leadQuery->orderByDesc('updated_at')->get();
        $byStage = $opportunities->groupBy('stage_id');

        $columns = $stages->map(function (CrmStage $stage) use ($byStage): array {
            $items = ($byStage->get($stage->id) ?? collect())->values();

            return [
                'stage' => $stage,
                'count' => $items->count(),
                'expected_revenue' => round((float) $items->sum('expected_revenue'), 2),
                'weighted_revenue' => round((float) $items->sum('weighted_revenue'), 2),
                'opportunities' => $items,
            ];
        })->values();

        return $this->success([
            'columns' => $columns,
            'totals' => [
                'count' => $opportunities->count(),
                'expected_revenue' => round((float) $opportunities->sum('expected_revenue'), 2),
                'weighted_revenue' => round((float) $opportunities->sum('weighted_revenue'), 2),
            ],
        ]);
    }
}
