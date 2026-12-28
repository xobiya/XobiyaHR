<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Models\CrmActivity;
use App\Services\Crm\CrmActivityService;
use App\Services\Crm\CrmAudit;
use Illuminate\Http\Request;

class CrmActivityController extends ApiController
{
    public function __construct(private readonly CrmActivityService $activityService)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = CrmActivity::query()
            ->where('company_id', $user->company_id)
            ->with(['lead', 'partner', 'activityType', 'user', 'completedBy']);

        if ($request->filled('lead_id')) {
            $query->where('lead_id', (int) $request->input('lead_id'));
        }
        if ($request->filled('partner_id')) {
            $query->where('partner_id', (int) $request->input('partner_id'));
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->boolean('overdue', false)) {
            $query->where('status', 'planned')
                ->whereNotNull('due_at')
                ->where('due_at', '<', now());
        }
        if ($request->filled('from') && $request->filled('to')) {
            $query->whereBetween('due_at', [$request->input('from'), $request->input('to')]);
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 30)));

        return $this->success($query->orderBy('due_at')->paginate($perPage));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'lead_id' => 'nullable|exists:crm_leads,id',
            'partner_id' => 'nullable|exists:res_partners,id',
            'activity_type_id' => 'nullable|exists:crm_activity_types,id',
            'activity_type' => 'nullable|in:call,email,meeting,todo,followup,custom,note',
            'summary' => 'required|string|max:255',
            'description' => 'nullable|string',
            'priority' => 'nullable|in:low,normal,high,urgent',
            'scheduled_start' => 'nullable|date',
            'scheduled_end' => 'nullable|date',
            'due_at' => 'nullable|date',
            'reminder_at' => 'nullable|date',
            'is_all_day' => 'boolean',
            'location' => 'nullable|string|max:255',
            'user_id' => 'nullable|exists:users,id',
        ]);

        if (($validated['activity_type'] ?? null) === 'note') {
            $validated['activity_type'] = 'todo';
        }

        $activity = $this->activityService->create($validated, $request->user());

        return $this->success($activity, 'Activity scheduled', 201);
    }

    public function update(Request $request, CrmActivity $activity)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $activity->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'summary' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'priority' => 'nullable|in:low,normal,high,urgent',
            'due_at' => 'nullable|date',
            'reminder_at' => 'nullable|date',
            'location' => 'nullable|string|max:255',
            'user_id' => 'nullable|exists:users,id',
        ]);

        $before = CrmAudit::snapshot($activity);
        $activity->update($validated);
        if ($activity->lead_id) {
            $this->activityService->syncLeadNextActivity((int) $activity->lead_id);
        }
        CrmAudit::log('activity_updated', 'crm_activity', $activity->id, $before, CrmAudit::snapshot($activity), $user->id, $activity->company_id);

        return $this->success($activity->fresh(['lead', 'partner', 'activityType', 'user']));
    }

    public function complete(Request $request, CrmActivity $activity)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $activity->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate(['outcome' => 'nullable|string|max:1000']);

        return $this->success($this->activityService->complete($activity, $user, $validated['outcome'] ?? null));
    }

    public function reschedule(Request $request, CrmActivity $activity)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $activity->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'due_at' => 'required|date',
            'reason' => 'nullable|string|max:255',
        ]);

        return $this->success($this->activityService->reschedule($activity, $validated['due_at'], $user, $validated['reason'] ?? null));
    }

    public function destroy(Request $request, CrmActivity $activity)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $activity->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $before = CrmAudit::snapshot($activity);
        $leadId = $activity->lead_id;
        $activity->delete();
        if ($leadId) {
            $this->activityService->syncLeadNextActivity((int) $leadId);
        }
        CrmAudit::log('activity_deleted', 'crm_activity', $activity->id, $before, null, $user->id, $activity->company_id);

        return $this->success(['deleted' => true]);
    }
}
