<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Services\Crm\CrmReportingService;
use Illuminate\Http\Request;

class CrmDashboardController extends ApiController
{
    public function __construct(private readonly CrmReportingService $reportingService)
    {
    }

    public function index(Request $request)
    {
        $filters = $request->only(['company_id', 'team_id', 'user_id', 'date_from', 'date_to']);

        return $this->success($this->reportingService->dashboard($request->user(), $filters));
    }
}
