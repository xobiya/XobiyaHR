<?php

namespace App\Http\Controllers\Api\Crm;

use App\Http\Controllers\Api\ApiController;
use App\Models\CrmActivityType;
use App\Models\CrmAuditLog;
use App\Models\CrmCampaign;
use App\Models\CrmLostReason;
use App\Models\CrmMedium;
use App\Models\CrmRecurringPlan;
use App\Models\CrmSetting;
use App\Models\CrmSource;
use App\Models\CrmStage;
use App\Models\CrmTag;
use App\Models\User;
use App\Services\Crm\CrmAudit;
use Illuminate\Http\Request;

class CrmConfigurationController extends ApiController
{
    public function overview(Request $request)
    {
        $cid = (int) $request->user()->company_id;

        return $this->success([
            'stages' => CrmStage::where('company_id', $cid)->with('teams')->orderBy('sequence')->get(),
            'lost_reasons' => CrmLostReason::where('company_id', $cid)->orderBy('name')->get(),
            'activity_types' => CrmActivityType::where('company_id', $cid)->orderBy('name')->get(),
            'sources' => CrmSource::where('company_id', $cid)->orderBy('name')->get(),
            'mediums' => CrmMedium::where('company_id', $cid)->orderBy('name')->get(),
            'campaigns' => CrmCampaign::where('company_id', $cid)->with('source')->orderBy('name')->get(),
            'tags' => CrmTag::where('company_id', $cid)->orderBy('name')->get(),
            'recurring_plans' => CrmRecurringPlan::where('company_id', $cid)->orderBy('sequence')->get(),
            'settings' => CrmSetting::where('company_id', $cid)->get(),
            'users' => User::where('company_id', $cid)->where('status', 'active')->select('id', 'name', 'email', 'role')->orderBy('name')->get(),
        ]);
    }

    public function stages(Request $request)
    {
        return $this->success(CrmStage::where('company_id', $request->user()->company_id)->orderBy('sequence')->get());
    }

    public function storeStage(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'sequence' => 'nullable|integer|min:1',
            'probability' => 'required|numeric|min:0|max:100',
            'is_won' => 'boolean',
            'fold' => 'boolean',
            'requirements' => 'nullable|string',
            'active' => 'boolean',
        ]);

        $stage = CrmStage::create(array_merge($validated, [
            'company_id' => $user->company_id,
            'sequence' => $validated['sequence'] ?? 50,
            'fold_opportunities' => (bool) ($validated['fold'] ?? false),
            'active' => $validated['active'] ?? true,
        ]));

        CrmAudit::log('stage_created', 'crm_stage', $stage->id, null, CrmAudit::snapshot($stage), $user->id, $user->company_id);

        return $this->success($stage, 'Stage created', 201);
    }

    public function updateStage(Request $request, CrmStage $stage)
    {
        $user = $request->user();
        if (! $user->is_super_admin && (int) $stage->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:120',
            'sequence' => 'sometimes|integer|min:1',
            'probability' => 'sometimes|numeric|min:0|max:100',
            'is_won' => 'sometimes|boolean',
            'fold' => 'sometimes|boolean',
            'requirements' => 'nullable|string',
            'active' => 'sometimes|boolean',
        ]);

        $before = CrmAudit::snapshot($stage);
        $stage->update($validated);
        CrmAudit::log('stage_updated', 'crm_stage', $stage->id, $before, CrmAudit::snapshot($stage), $user->id, $stage->company_id);

        return $this->success($stage->fresh());
    }

    public function storeLostReason(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate(['name' => 'required|string|max:150', 'active' => 'boolean']);
        $item = CrmLostReason::create(array_merge($validated, ['company_id' => $user->company_id, 'active' => $validated['active'] ?? true]));

        return $this->success($item, 'Lost reason created', 201);
    }

    public function storeSource(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'code' => 'required|string|max:60',
            'description' => 'nullable|string',
            'active' => 'boolean',
        ]);

        $item = CrmSource::create(array_merge($validated, ['company_id' => $user->company_id, 'active' => $validated['active'] ?? true]));

        return $this->success($item, 'Source created', 201);
    }

    public function storeMedium(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'code' => 'required|string|max:60',
            'description' => 'nullable|string',
            'active' => 'boolean',
        ]);

        $item = CrmMedium::create(array_merge($validated, ['company_id' => $user->company_id, 'active' => $validated['active'] ?? true]));

        return $this->success($item, 'Medium created', 201);
    }

    public function storeCampaign(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'code' => 'required|string|max:60',
            'source_id' => 'nullable|exists:crm_sources,id',
            'budget' => 'nullable|numeric|min:0',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date',
            'description' => 'nullable|string',
            'active' => 'boolean',
        ]);

        $item = CrmCampaign::create(array_merge($validated, ['company_id' => $user->company_id, 'active' => $validated['active'] ?? true]));

        return $this->success($item->load('source'), 'Campaign created', 201);
    }

    public function storeActivityType(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'category' => 'required|in:call,email,meeting,todo,followup,custom',
            'color' => 'nullable|string|max:30',
            'default_duration_minutes' => 'nullable|integer|min:5',
            'active' => 'boolean',
        ]);

        $item = CrmActivityType::create(array_merge($validated, ['company_id' => $user->company_id, 'active' => $validated['active'] ?? true]));

        return $this->success($item, 'Activity type created', 201);
    }

    public function storeTag(Request $request)
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => 'required|string|max:80',
            'color' => 'nullable|string|max:30',
            'active' => 'boolean',
        ]);

        $item = CrmTag::create(array_merge($validated, ['company_id' => $user->company_id, 'active' => $validated['active'] ?? true]));

        return $this->success($item, 'Tag created', 201);
    }

    /** Generic tenant-safe update for configuration dictionaries. */
    private function updateConfigItem(Request $request, \Illuminate\Database\Eloquent\Model $item, array $rules): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if ((int) $item->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }
        $validated = $request->validate($rules);
        $before = CrmAudit::snapshot($item);
        $item->update($validated);
        CrmAudit::log('configuration_updated', $item->getTable(), $item->id, $before, CrmAudit::snapshot($item), $user->id, $user->company_id);

        return $this->success($item->fresh());
    }

    /** Generic tenant-safe delete for configuration dictionaries. */
    private function destroyConfigItem(Request $request, \Illuminate\Database\Eloquent\Model $item): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if ((int) $item->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }
        $before = CrmAudit::snapshot($item);
        $item->delete();
        CrmAudit::log('configuration_deleted', $item->getTable(), $item->id, $before, null, $user->id, $user->company_id);

        return $this->success(['deleted' => true]);
    }

    public function updateLostReason(Request $request, CrmLostReason $reason)
    {
        return $this->updateConfigItem($request, $reason, ['name' => 'sometimes|string|max:150', 'active' => 'boolean']);
    }

    public function destroyLostReason(Request $request, CrmLostReason $reason)
    {
        return $this->destroyConfigItem($request, $reason);
    }

    public function updateSource(Request $request, CrmSource $source)
    {
        return $this->updateConfigItem($request, $source, ['name' => 'sometimes|string|max:150', 'code' => 'sometimes|string|max:60', 'description' => 'nullable|string', 'active' => 'boolean']);
    }

    public function destroySource(Request $request, CrmSource $source)
    {
        return $this->destroyConfigItem($request, $source);
    }

    public function updateMedium(Request $request, CrmMedium $medium)
    {
        return $this->updateConfigItem($request, $medium, ['name' => 'sometimes|string|max:150', 'code' => 'sometimes|string|max:60', 'description' => 'nullable|string', 'active' => 'boolean']);
    }

    public function destroyMedium(Request $request, CrmMedium $medium)
    {
        return $this->destroyConfigItem($request, $medium);
    }

    public function updateCampaign(Request $request, CrmCampaign $campaign)
    {
        return $this->updateConfigItem($request, $campaign, [
            'name' => 'sometimes|string|max:150', 'code' => 'sometimes|string|max:60',
            'source_id' => 'nullable|exists:crm_sources,id', 'budget' => 'nullable|numeric|min:0',
            'starts_at' => 'nullable|date', 'ends_at' => 'nullable|date',
            'description' => 'nullable|string', 'active' => 'boolean',
        ]);
    }

    public function destroyCampaign(Request $request, CrmCampaign $campaign)
    {
        return $this->destroyConfigItem($request, $campaign);
    }

    public function updateActivityType(Request $request, CrmActivityType $activityType)
    {
        return $this->updateConfigItem($request, $activityType, [
            'name' => 'sometimes|string|max:100', 'category' => 'sometimes|in:call,email,meeting,todo,followup,custom',
            'color' => 'nullable|string|max:30', 'default_duration_minutes' => 'nullable|integer|min:5', 'active' => 'boolean',
        ]);
    }

    public function destroyActivityType(Request $request, CrmActivityType $activityType)
    {
        return $this->destroyConfigItem($request, $activityType);
    }

    public function updateTag(Request $request, CrmTag $tag)
    {
        return $this->updateConfigItem($request, $tag, ['name' => 'sometimes|string|max:80', 'color' => 'nullable|string|max:30', 'active' => 'boolean']);
    }

    public function destroyTag(Request $request, CrmTag $tag)
    {
        return $this->destroyConfigItem($request, $tag);
    }

    /** Restrict a stage to a specific sales team (add to crm_stage_team). */
    public function attachStageTeam(Request $request, CrmStage $stage)
    {
        $user = $request->user();
        if ((int) $stage->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }
        $validated = $request->validate(['team_id' => 'required|exists:crm_teams,id']);
        if (! \App\Models\CrmTeam::query()->where('company_id', $user->company_id)->whereKey($validated['team_id'])->exists()) {
            return $this->error('Team does not belong to this company.', 422);
        }
        \App\Models\CrmStageTeam::firstOrCreate(['stage_id' => $stage->id, 'team_id' => (int) $validated['team_id']]);
        CrmAudit::log('stage_team_attached', 'crm_stage', $stage->id, null, ['team_id' => (int) $validated['team_id']], $user->id, $user->company_id);

        return $this->success($stage->load('teams'), 'Stage team restriction added', 201);
    }

    public function detachStageTeam(Request $request, CrmStage $stage, int $teamId)
    {
        $user = $request->user();
        if ((int) $stage->company_id !== (int) $user->company_id) {
            return $this->error('Unauthorized', 403);
        }
        \App\Models\CrmStageTeam::where('stage_id', $stage->id)->where('team_id', $teamId)->delete();
        CrmAudit::log('stage_team_detached', 'crm_stage', $stage->id, ['team_id' => $teamId], null, $user->id, $user->company_id);

        return $this->success($stage->load('teams'));
    }

    public function auditLogs(Request $request)
    {
        $logs = CrmAuditLog::where('company_id', $request->user()->company_id)
            ->with('user')
            ->latest()
            ->paginate(40);

        return $this->success($logs);
    }
}
