<?php

namespace App\Services\Crm;

use App\Models\CrmActivity;
use App\Models\CrmLead;
use App\Models\CrmStage;
use App\Models\ResPartner;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Real SQL aggregations for the 17 CRM dashboard KPIs and operational reports.
 * Compatible with SQLite, MySQL, and PostgreSQL.
 */
class CrmReportingService
{
    public function dashboard(User $user, array $filters = []): array
    {
        $companyId = ($user->is_super_admin && ! empty($filters['company_id']))
            ? (int) $filters['company_id']
            : (int) $user->company_id;

        $baseQuery = CrmAccess::scopeLeadQuery(CrmLead::query(), $user, $companyId);
        $this->applyDateAndOrgFilters($baseQuery, $filters);

        $totalLeads = (clone $baseQuery)->where('type', 'lead')->count();
        $totalOpportunities = (clone $baseQuery)->where('type', 'opportunity')->count();
        $openOpportunities = (clone $baseQuery)->where('type', 'opportunity')->where('active', true)
            ->where('won_status', 'pending')->count();
        $wonCount = (clone $baseQuery)->where('won_status', 'won')->count();
        $lostCount = (clone $baseQuery)->where('won_status', 'lost')->count();

        $pipelineValue = (float) ((clone $baseQuery)
            ->where('type', 'opportunity')
            ->where('active', true)
            ->where('won_status', 'pending')
            ->sum('expected_revenue') ?? 0);

        $weightedPipelineValue = (float) ((clone $baseQuery)
            ->where('type', 'opportunity')
            ->where('active', true)
            ->where('won_status', 'pending')
            ->sum('weighted_revenue') ?? 0);

        $wonRevenue = (float) ((clone $baseQuery)
            ->where('won_status', 'won')
            ->sum('expected_revenue') ?? 0);

        $lostRevenue = (float) ((clone $baseQuery)
            ->where('won_status', 'lost')
            ->sum('expected_revenue') ?? 0);

        $totalRecords = $totalLeads + $totalOpportunities;
        $convertedCount = (clone $baseQuery)->whereNotNull('date_conversion')->count();
        $conversionRate = $totalRecords > 0 ? round(($convertedCount / $totalRecords) * 100, 2) : 0.0;

        $decided = $wonCount + $lostCount;
        $winRate = $decided > 0 ? round(($wonCount / $decided) * 100, 2) : 0.0;
        $avgDealSize = $wonCount > 0 ? round($wonRevenue / $wonCount, 2) : 0.0;

        $avgSalesCycleDays = $this->averageSalesCycleDays($companyId, $filters);

        $activeCustomers = ResPartner::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_customer', true)
            ->where('active', true)
            ->count();

        $activityQuery = CrmActivity::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->when(! empty($filters['user_id']), fn ($q) => $q->where('user_id', (int) $filters['user_id']));

        $plannedActivities = (clone $activityQuery)->where('status', 'planned')->count();
        $overdueActivities = (clone $activityQuery)
            ->where('status', 'planned')
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->count();
        $completedActivities = (clone $activityQuery)->where('status', 'completed')->count();

        return [
            'kpis' => [
                'total_leads' => $totalLeads,
                'total_opportunities' => $totalOpportunities,
                'open_opportunities' => $openOpportunities,
                'won_opportunities' => $wonCount,
                'lost_opportunities' => $lostCount,
                'pipeline_value' => round($pipelineValue, 2),
                'weighted_pipeline_value' => round($weightedPipelineValue, 2),
                'won_revenue' => round($wonRevenue, 2),
                'lost_revenue' => round($lostRevenue, 2),
                'conversion_rate' => $conversionRate,
                'win_rate' => $winRate,
                'average_deal_size' => $avgDealSize,
                'average_sales_cycle_days' => $avgSalesCycleDays,
                'active_customers' => $activeCustomers,
                'planned_activities' => $plannedActivities,
                'overdue_activities' => $overdueActivities,
                'completed_activities' => $completedActivities,
            ],
            'pipeline_by_stage' => $this->pipelineByStage($user, $companyId, $filters),
            'won_vs_lost' => [
                ['label' => 'Won', 'count' => $wonCount, 'revenue' => round($wonRevenue, 2)],
                ['label' => 'Lost', 'count' => $lostCount, 'revenue' => round($lostRevenue, 2)],
            ],
            'top_sources' => $this->bySource($user, $companyId, $filters),
        ];
    }

    public function pipelineByStage(User $user, ?int $companyId = null, array $filters = []): array
    {
        $cid = $companyId ?? (int) $user->company_id;
        $stages = CrmStage::withoutGlobalScopes()
            ->where('company_id', $cid)
            ->where('active', true)
            ->orderBy('sequence')
            ->get();

        $leadQuery = CrmAccess::scopeLeadQuery(CrmLead::query(), $user, $cid)
            ->where('type', 'opportunity');
        $this->applyDateAndOrgFilters($leadQuery, $filters);

        $grouped = $leadQuery
            ->selectRaw('stage_id, COUNT(*) as deal_count, COALESCE(SUM(expected_revenue), 0) as total_expected, COALESCE(SUM(weighted_revenue), 0) as total_weighted')
            ->groupBy('stage_id')
            ->get()
            ->keyBy('stage_id');

        return $stages->map(function (CrmStage $stage) use ($grouped): array {
            $row = $grouped->get($stage->id);

            return [
                'stage_id' => $stage->id,
                'name' => $stage->name,
                'sequence' => $stage->sequence,
                'probability' => (float) $stage->probability,
                'is_won' => (bool) $stage->is_won,
                'deal_count' => (int) ($row->deal_count ?? 0),
                'expected_revenue' => round((float) ($row->total_expected ?? 0), 2),
                'weighted_revenue' => round((float) ($row->total_weighted ?? 0), 2),
            ];
        })->values()->all();
    }

    public function lostAnalysis(User $user, array $filters = []): array
    {
        $cid = (int) $user->company_id;
        $query = CrmAccess::scopeLeadQuery(CrmLead::query(), $user, $cid)
            ->where('won_status', 'lost');
        $this->applyDateAndOrgFilters($query, $filters);

        $rows = $query
            ->leftJoin('crm_lost_reasons', 'crm_leads.lost_reason_id', '=', 'crm_lost_reasons.id')
            ->selectRaw("COALESCE(crm_lost_reasons.name, 'Unspecified') as reason, COUNT(*) as lost_count, COALESCE(SUM(crm_leads.expected_revenue), 0) as lost_revenue")
            ->groupBy('reason')
            ->orderByDesc('lost_count')
            ->get();

        return $rows->toArray();
    }

    public function bySource(User $user, ?int $companyId = null, array $filters = []): array
    {
        $cid = $companyId ?? (int) $user->company_id;
        $query = CrmAccess::scopeLeadQuery(CrmLead::query(), $user, $cid);
        $this->applyDateAndOrgFilters($query, $filters);

        return $query
            ->leftJoin('crm_sources', 'crm_leads.source_id', '=', 'crm_sources.id')
            ->selectRaw("COALESCE(crm_sources.name, crm_leads.source, 'Direct / Unattributed') as source_name, COUNT(*) as total_count, SUM(CASE WHEN crm_leads.date_conversion IS NOT NULL THEN 1 ELSE 0 END) as converted_count, SUM(CASE WHEN crm_leads.won_status = 'won' THEN 1 ELSE 0 END) as won_count, COALESCE(SUM(CASE WHEN crm_leads.won_status = 'won' THEN crm_leads.expected_revenue ELSE 0 END), 0) as won_revenue")
            ->groupBy('source_name')
            ->orderByDesc('total_count')
            ->get()
            ->toArray();
    }

    public function byCampaign(User $user, array $filters = []): array
    {
        $cid = (int) $user->company_id;
        $query = CrmAccess::scopeLeadQuery(CrmLead::query(), $user, $cid);
        $this->applyDateAndOrgFilters($query, $filters);

        return $query
            ->leftJoin('crm_campaigns', 'crm_leads.campaign_id', '=', 'crm_campaigns.id')
            ->selectRaw("COALESCE(crm_campaigns.name, crm_leads.campaign, 'No Campaign') as campaign_name, COUNT(*) as total_count, SUM(CASE WHEN crm_leads.won_status = 'won' THEN 1 ELSE 0 END) as won_count, COALESCE(SUM(crm_leads.expected_revenue), 0) as pipeline_revenue, COALESCE(SUM(CASE WHEN crm_leads.won_status = 'won' THEN crm_leads.expected_revenue ELSE 0 END), 0) as won_revenue")
            ->groupBy('campaign_name')
            ->orderByDesc('total_count')
            ->get()
            ->toArray();
    }

    public function bySalesperson(User $user, array $filters = []): array
    {
        $cid = (int) $user->company_id;
        $query = CrmAccess::scopeLeadQuery(CrmLead::query(), $user, $cid);
        $this->applyDateAndOrgFilters($query, $filters);

        return $query
            ->leftJoin('users', 'crm_leads.user_id', '=', 'users.id')
            ->selectRaw("crm_leads.user_id, COALESCE(users.name, 'Unassigned') as salesperson, COUNT(*) as total_records, SUM(CASE WHEN crm_leads.won_status = 'won' THEN 1 ELSE 0 END) as won_count, SUM(CASE WHEN crm_leads.won_status = 'lost' THEN 1 ELSE 0 END) as lost_count, COALESCE(SUM(CASE WHEN crm_leads.won_status = 'pending' AND crm_leads.type = 'opportunity' THEN crm_leads.expected_revenue ELSE 0 END), 0) as open_pipeline, COALESCE(SUM(CASE WHEN crm_leads.won_status = 'won' THEN crm_leads.expected_revenue ELSE 0 END), 0) as won_revenue")
            ->groupBy('crm_leads.user_id', 'users.name')
            ->orderByDesc('won_revenue')
            ->get()
            ->toArray();
    }

    public function byTeam(User $user, array $filters = []): array
    {
        $cid = (int) $user->company_id;
        $query = CrmAccess::scopeLeadQuery(CrmLead::query(), $user, $cid);
        $this->applyDateAndOrgFilters($query, $filters);

        return $query
            ->leftJoin('crm_teams', 'crm_leads.team_id', '=', 'crm_teams.id')
            ->selectRaw("crm_leads.team_id, COALESCE(crm_teams.name, 'Unassigned Team') as team_name, COUNT(*) as total_records, SUM(CASE WHEN crm_leads.won_status = 'won' THEN 1 ELSE 0 END) as won_count, COALESCE(SUM(CASE WHEN crm_leads.won_status = 'pending' AND crm_leads.type = 'opportunity' THEN crm_leads.weighted_revenue ELSE 0 END), 0) as weighted_pipeline, COALESCE(SUM(CASE WHEN crm_leads.won_status = 'won' THEN crm_leads.expected_revenue ELSE 0 END), 0) as won_revenue")
            ->groupBy('crm_leads.team_id', 'crm_teams.name')
            ->orderByDesc('won_revenue')
            ->get()
            ->toArray();
    }

    public function activitySummary(User $user, array $filters = []): array
    {
        $cid = (int) $user->company_id;

        return CrmActivity::withoutGlobalScopes()
            ->where('company_id', $cid)
            ->when(! empty($filters['user_id']), fn ($q) => $q->where('user_id', (int) $filters['user_id']))
            ->selectRaw("activity_type, COUNT(*) as total, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN status = 'planned' AND due_at < ? THEN 1 ELSE 0 END) as overdue", [now()])
            ->groupBy('activity_type')
            ->get()
            ->toArray();
    }

    private function applyDateAndOrgFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['team_id'])) {
            $query->where('crm_leads.team_id', (int) $filters['team_id']);
        }
        if (! empty($filters['user_id'])) {
            $query->where('crm_leads.user_id', (int) $filters['user_id']);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('crm_leads.created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('crm_leads.created_at', '<=', $filters['date_to']);
        }
    }

    private function averageSalesCycleDays(int $companyId, array $filters): float
    {
        $driver = DB::getDriverName();
        $expr = $driver === 'sqlite'
            ? 'AVG(julianday(date_closed) - julianday(COALESCE(date_open, created_at))) as avg_days'
            : 'AVG(DATEDIFF(date_closed, COALESCE(date_open, created_at))) as avg_days';

        $row = CrmLead::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('won_status', 'won')
            ->whereNotNull('date_closed')
            ->when(! empty($filters['team_id']), fn ($q) => $q->where('team_id', (int) $filters['team_id']))
            ->when(! empty($filters['user_id']), fn ($q) => $q->where('user_id', (int) $filters['user_id']))
            ->selectRaw($expr)
            ->first();

        return round(max(0.0, (float) ($row->avg_days ?? 0)), 1);
    }
}
