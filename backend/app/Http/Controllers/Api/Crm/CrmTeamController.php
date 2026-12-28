<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Models\CrmAssignmentRule;
use App\Models\CrmTeam;
use App\Models\CrmTeamMember;
use App\Models\CrmTeamTarget;
use App\Services\Crm\CrmAudit;
use Illuminate\Http\Request;

class CrmTeamController extends ApiController
{
    public function index(Request $request)
    {
        $user = $request->user();
        $teams = CrmTeam::where('company_id', $user->company_id)
            ->with(['leader', 'members.user', 'targets'])
            ->withCount('leads')
            ->orderBy('name')
            ->get();

        return $this->success($teams);
    }

    public function show(Request $request, CrmTeam $team)
    {
        if (! $request->user()->is_super_admin && (int) $team->company_id !== (int) $request->user()->company_id) {
            return $this->error('Unauthorized', 403);
        }

        return $this->success($team->load(['leader', 'members.user', 'targets', 'leads.stage']));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'alias_name' => 'nullable|string|max:100',
            'leader_id' => 'nullable|exists:users,id',
            'use_leads' => 'boolean',
            'use_opportunities' => 'boolean',
            'assignment_max' => 'nullable|integer|min:0',
            'assignment_enabled' => 'boolean',
            'active' => 'boolean',
            'member_ids' => 'nullable|array',
            'member_ids.*' => 'exists:users,id',
        ]);

        $memberIds = $validated['member_ids'] ?? [];
        unset($validated['member_ids']);

        $team = CrmTeam::create(array_merge($validated, [
            'company_id' => $user->company_id,
            'active' => $validated['active'] ?? true,
        ]));

        foreach ($memberIds as $uid) {
            CrmTeamMember::firstOrCreate(
                ['team_id' => $team->id, 'user_id' => (int) $uid],
                ['active' => true]
            );
        }

        CrmAudit::log('team_created', 'crm_team', $team->id, null, CrmAudit::snapshot($team), $user->id, $user->company_id);

        return $this->success($team->load(['leader', 'members.user', 'targets']), 'Sales team created', 201);
    }

    public function update(Request $request, CrmTeam $team)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $team->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:150',
            'alias_name' => 'nullable|string|max:100',
            'leader_id' => 'nullable|exists:users,id',
            'use_leads' => 'sometimes|boolean',
            'use_opportunities' => 'sometimes|boolean',
            'assignment_max' => 'nullable|integer|min:0',
            'assignment_enabled' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
            'member_ids' => 'nullable|array',
            'member_ids.*' => 'exists:users,id',
        ]);

        $before = CrmAudit::snapshot($team);
        $memberIds = $validated['member_ids'] ?? null;
        unset($validated['member_ids']);

        $team->update($validated);

        if (is_array($memberIds)) {
            CrmTeamMember::where('team_id', $team->id)->whereNotIn('user_id', $memberIds)->delete();
            foreach ($memberIds as $uid) {
                CrmTeamMember::firstOrCreate(
                    ['team_id' => $team->id, 'user_id' => (int) $uid],
                    ['active' => true]
                );
            }
        }

        CrmAudit::log('team_updated', 'crm_team', $team->id, $before, CrmAudit::snapshot($team), $user->id, $team->company_id);

        return $this->success($team->fresh(['leader', 'members.user', 'targets']));
    }

    public function destroy(Request $request, CrmTeam $team)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $team->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $before = CrmAudit::snapshot($team);
        $team->delete();
        CrmAudit::log('team_deleted', 'crm_team', $team->id, $before, null, $user->id, $team->company_id);

        return $this->success(['deleted' => true]);
    }

    public function storeTarget(Request $request, CrmTeam $team)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $team->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'revenue_target' => 'required|numeric|min:0',
            'leads_target' => 'nullable|integer|min:0',
            'won_target' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $target = CrmTeamTarget::updateOrCreate(
            [
                'company_id' => $team->company_id,
                'team_id' => $team->id,
                'period_start' => $validated['period_start'],
            ],
            $validated
        );

        return $this->success($target, 'Team target saved', 201);
    }

    public function assignmentRules(Request $request)
    {
        $rules = CrmAssignmentRule::where('company_id', $request->user()->company_id)
            ->with('team')
            ->orderBy('priority')
            ->get();

        return $this->success($rules);
    }

    public function storeAssignmentRule(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'team_id' => 'required|exists:crm_teams,id',
            'source_id' => 'nullable|exists:crm_sources,id',
            'campaign_id' => 'nullable|exists:crm_campaigns,id',
            'medium_id' => 'nullable|exists:crm_mediums,id',
            'country' => 'nullable|string|max:100',
            'max_leads_per_user' => 'nullable|integer|min:0',
            'priority' => 'nullable|integer|min:1',
            'assignment_mode' => 'nullable|in:round_robin,least_loaded,manual',
            'active' => 'boolean',
        ]);

        $rule = CrmAssignmentRule::create(array_merge($validated, [
            'company_id' => $user->company_id,
            'active' => $validated['active'] ?? true,
        ]));

        return $this->success($rule->load('team'), 'Assignment rule created', 201);
    }

    /** Real SQL team performance summary: pipeline, won/lost and target attainment. */
    public function performance(Request $request, CrmTeam $team)
    {
        $user = $request->user();
        if ((int) $team->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $base = \App\Models\CrmLead::query()
            ->where('company_id', $user->company_id)
            ->where('team_id', $team->id);
        if (! $request->boolean('all_time', false) && $request->filled('date_from') && $request->filled('date_to')) {
            $base->whereBetween('created_at', [$request->input('date_from'), $request->input('date_to')]);
        }

        $targets = CrmTeamTarget::where('company_id', $user->company_id)
            ->where('team_id', $team->id)
            ->orderByDesc('period_start')
            ->get();

        return $this->success([
            'team' => $team->load(['leader', 'members.user']),
            'total_records' => (clone $base)->count(),
            'open_opportunities' => (clone $base)->where('type', 'opportunity')->where('active', true)
                ->where('won_status', 'pending')->count(),
            'won_count' => (clone $base)->where('won_status', 'won')->count(),
            'lost_count' => (clone $base)->where('won_status', 'lost')->count(),
            'pipeline_value' => round((float) (clone $base)->where('type', 'opportunity')
                ->where('active', true)->where('won_status', 'pending')->sum('expected_revenue'), 2),
            'weighted_pipeline_value' => round((float) (clone $base)->where('type', 'opportunity')
                ->where('active', true)->where('won_status', 'pending')->sum('weighted_revenue'), 2),
            'won_revenue' => round((float) (clone $base)->where('won_status', 'won')->sum('expected_revenue'), 2),
            'by_salesperson' => (clone $base)->select('user_id',
                    \Illuminate\Support\Facades\DB::raw('COUNT(*) as total'),
                    \Illuminate\Support\Facades\DB::raw('SUM(CASE WHEN won_status = "won" THEN 1 ELSE 0 END) as won'),
                    \Illuminate\Support\Facades\DB::raw('COALESCE(SUM(expected_revenue),0) as expected_revenue'),
                    \Illuminate\Support\Facades\DB::raw('COALESCE(SUM(weighted_revenue),0) as weighted_revenue'))
                ->groupBy('user_id')->with('user:id,name')->get(),
            'targets' => $targets,
        ]);
    }

    public function members(Request $request, CrmTeam $team)
    {
        if ((int) $team->company_id !== (int) $request->user()->company_id) {
            return $this->error('Unauthorized', 403);
        }

        return $this->success(\App\Models\CrmTeamMember::query()
            ->where('company_id', $request->user()->company_id)
            ->where('team_id', $team->id)
            ->with('user:id,name,email,role')
            ->orderBy('id')
            ->get());
    }

    public function addMember(Request $request, CrmTeam $team)
    {
        $user = $request->user();
        if ((int) $team->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'assignment_max' => 'nullable|integer|min:0',
            'assignment_optout' => 'boolean',
            'assignment_domain' => 'nullable|string|max:500',
            'active' => 'boolean',
        ]);
        if (! \App\Models\User::where('company_id', $user->company_id)->whereKey($validated['user_id'])->exists()) {
            return $this->error('Salesperson does not belong to this company.', 422);
        }
        if (\App\Models\CrmTeamMember::query()->where('team_id', $team->id)->where('user_id', $validated['user_id'])->exists()) {
            return $this->error('User is already a member of this team.', 422);
        }

        $member = \App\Models\CrmTeamMember::create(array_merge([
            'company_id' => $user->company_id,
            'team_id' => $team->id,
            'assignment_max' => 30,
            'assignment_optout' => false,
            'active' => true,
        ], $validated));
        CrmAudit::log('team_member_added', 'crm_team_member', $member->id, null, CrmAudit::snapshot($member), $user->id, $user->company_id);

        return $this->success($member->load('user:id,name,email'), 'Team member added', 201);
    }

    public function updateMember(Request $request, CrmTeam $team, \App\Models\CrmTeamMember $member)
    {
        $user = $request->user();
        if ((int) $member->company_id !== (int) $user->company_id || (int) $member->team_id !== (int) $team->id) {
            return $this->error('Unauthorized', 403);
        }
        $validated = $request->validate([
            'assignment_max' => 'nullable|integer|min:0',
            'assignment_optout' => 'boolean',
            'assignment_domain' => 'nullable|string|max:500',
            'active' => 'boolean',
        ]);
        $before = CrmAudit::snapshot($member);
        $member->update($validated);
        CrmAudit::log('team_member_updated', 'crm_team_member', $member->id, $before, CrmAudit::snapshot($member), $user->id, $user->company_id);

        return $this->success($member->fresh(['user:id,name,email']));
    }

    public function removeMember(Request $request, CrmTeam $team, \App\Models\CrmTeamMember $member)
    {
        $user = $request->user();
        if ((int) $member->company_id !== (int) $user->company_id || (int) $member->team_id !== (int) $team->id) {
            return $this->error('Unauthorized', 403);
        }
        $before = CrmAudit::snapshot($member);
        $member->delete();
        CrmAudit::log('team_member_removed', 'crm_team_member', $member->id, $before, null, $user->id, $user->company_id);

        return $this->success(['deleted' => true]);
    }

    public function updateAssignmentRule(Request $request, \App\Models\CrmAssignmentRule $rule)
    {
        $user = $request->user();
        if ((int) $rule->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }
        $validated = $request->validate([
            'name' => 'sometimes|string|max:150',
            'team_id' => 'sometimes|exists:crm_teams,id',
            'assignment_mode' => 'sometimes|in:round_robin,least_loaded,manual',
            'max_leads_per_user' => 'nullable|integer|min:0',
            'priority' => 'nullable|integer|min:1',
            'active' => 'boolean',
        ]);
        $before = CrmAudit::snapshot($rule);
        $rule->update($validated);
        CrmAudit::log('assignment_rule_updated', 'crm_assignment_rule', $rule->id, $before, CrmAudit::snapshot($rule), $user->id, $user->company_id);

        return $this->success($rule->fresh(['team']));
    }

    public function destroyAssignmentRule(Request $request, \App\Models\CrmAssignmentRule $rule)
    {
        $user = $request->user();
        if ((int) $rule->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }
        $before = CrmAudit::snapshot($rule);
        $rule->delete();
        CrmAudit::log('assignment_rule_deleted', 'crm_assignment_rule', $rule->id, $before, null, $user->id, $user->company_id);

        return $this->success(['deleted' => true]);
    }
}
