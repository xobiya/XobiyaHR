<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Services\Crm\CrmReportingService;
use Illuminate\Http\Request;

class CrmReportController extends ApiController
{
    public function __construct(private readonly CrmReportingService $reportingService)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $filters = $request->only(['company_id', 'team_id', 'user_id', 'date_from', 'date_to']);

        return $this->success([
            'dashboard' => $this->reportingService->dashboard($user, $filters),
            'pipeline' => $this->reportingService->pipelineByStage($user, null, $filters),
            'lost_analysis' => $this->reportingService->lostAnalysis($user, $filters),
            'by_source' => $this->reportingService->bySource($user, null, $filters),
            'by_campaign' => $this->reportingService->byCampaign($user, $filters),
            'by_salesperson' => $this->reportingService->bySalesperson($user, $filters),
            'by_team' => $this->reportingService->byTeam($user, $filters),
            'activities' => $this->reportingService->activitySummary($user, $filters),
        ]);
    }
}
