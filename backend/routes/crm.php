<?php

use App\Http\Controllers\Api\Crm\CrmActivityController;
use App\Http\Controllers\Api\Crm\CrmCommunicationController;
use App\Http\Controllers\Api\Crm\CrmConfigurationController;
use App\Http\Controllers\Api\Crm\CrmContactController;
use App\Http\Controllers\Api\Crm\CrmCustomerController;
use App\Http\Controllers\Api\Crm\CrmDashboardController;
use App\Http\Controllers\Api\Crm\CrmLeadController;
use App\Http\Controllers\Api\Crm\CrmLostReasonController;
use App\Http\Controllers\Api\Crm\CrmOpportunityController;
use App\Http\Controllers\Api\Crm\CrmPipelineController;
use App\Http\Controllers\Api\Crm\CrmRecurringPlanController;
use App\Http\Controllers\Api\Crm\CrmReportController;
use App\Http\Controllers\Api\Crm\CrmScoringFieldController;
use App\Http\Controllers\Api\Crm\CrmScoringFrequencyController;
use App\Http\Controllers\Api\Crm\CrmSettingController;
use App\Http\Controllers\Api\Crm\CrmStageController;
use App\Http\Controllers\Api\Crm\CrmTagController;
use App\Http\Controllers\Api\Crm\CrmTeamController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::prefix('crm')->group(function (): void {
        // Dashboard & Reports
        Route::get('/dashboard', [CrmDashboardController::class, 'index'])->middleware('crm.permission:crm.view');
        Route::get('/reports', [CrmReportController::class, 'index'])->middleware('crm.permission:crm.report.view');

        // Leads
        Route::get('/leads', [CrmLeadController::class, 'index'])->middleware('crm.permission:crm.view');
        Route::post('/leads', [CrmLeadController::class, 'store'])->middleware('crm.permission:crm.lead.create');
        Route::get('/leads/duplicates', [CrmLeadController::class, 'checkDuplicates'])->middleware('crm.permission:crm.view');
        Route::get('/leads/export', [CrmLeadController::class, 'exportCsv'])->middleware('crm.permission:crm.export');
        Route::post('/leads/import', [CrmLeadController::class, 'importCsv'])->middleware('crm.permission:crm.lead.create');
        Route::post('/leads/bulk', [CrmLeadController::class, 'bulkAction'])->middleware('crm.permission:crm.lead.edit');
        Route::get('/leads/{lead}', [CrmLeadController::class, 'show'])->middleware('crm.permission:crm.view');
        Route::put('/leads/{lead}', [CrmLeadController::class, 'update'])->middleware('crm.permission:crm.lead.edit');
        Route::delete('/leads/{lead}', [CrmLeadController::class, 'destroy'])->middleware('crm.permission:crm.lead.delete');
        Route::post('/leads/{lead}/assign', [CrmLeadController::class, 'assign'])->middleware('crm.permission:crm.lead.assign');
        Route::post('/leads/{lead}/convert', [CrmLeadController::class, 'convert'])->middleware('crm.permission:crm.lead.convert');
        Route::post('/leads/{lead}/mark-won', [CrmLeadController::class, 'markWon'])->middleware('crm.permission:crm.opportunity.manage');
        Route::post('/leads/{lead}/mark-lost', [CrmLeadController::class, 'markLost'])->middleware('crm.permission:crm.opportunity.manage');
        Route::post('/leads/{lead}/restore', [CrmLeadController::class, 'restore'])->middleware('crm.permission:crm.reopen');
        Route::get('/leads/{lead}/timeline', [CrmCommunicationController::class, 'timeline'])->middleware('crm.permission:crm.view');

        // Opportunities & Pipeline
        Route::get('/opportunities', [CrmOpportunityController::class, 'index'])->middleware('crm.permission:crm.view');
        Route::post('/opportunities/{opportunity}/stage', [CrmOpportunityController::class, 'moveStage'])->middleware('crm.permission:crm.opportunity.manage');
        Route::post('/opportunities/{opportunity}/quotation', [CrmOpportunityController::class, 'linkQuotation'])->middleware('crm.permission:crm.opportunity.manage');
        Route::post('/opportunities/{opportunity}/create-quotation', [CrmOpportunityController::class, 'createQuotation'])->middleware('crm.permission:crm.opportunity.manage');
        Route::get('/pipeline', [CrmPipelineController::class, 'index'])->middleware('crm.permission:crm.view');

        // Customers & Contacts
        Route::get('/customers', [CrmCustomerController::class, 'index'])->middleware('crm.permission:crm.view');
        Route::post('/customers', [CrmCustomerController::class, 'store'])->middleware('crm.permission:crm.customer.manage');
        Route::get('/customers/{customer}', [CrmCustomerController::class, 'show'])->middleware('crm.permission:crm.view');
        Route::get('/customers/{customer}/related', [CrmCustomerController::class, 'related'])->middleware('crm.permission:crm.view');
        Route::put('/customers/{customer}', [CrmCustomerController::class, 'update'])->middleware('crm.permission:crm.customer.manage');
        Route::delete('/customers/{customer}', [CrmCustomerController::class, 'destroy'])->middleware('crm.permission:crm.customer.manage');

        Route::get('/contacts', [CrmContactController::class, 'index'])->middleware('crm.permission:crm.view');
        Route::post('/contacts', [CrmContactController::class, 'store'])->middleware('crm.permission:crm.customer.manage');
        Route::put('/contacts/{contact}', [CrmContactController::class, 'update'])->middleware('crm.permission:crm.customer.manage');
        Route::delete('/contacts/{contact}', [CrmContactController::class, 'destroy'])->middleware('crm.permission:crm.customer.manage');

        // Teams, Targets & Assignment Rules
        Route::get('/teams', [CrmTeamController::class, 'index'])->middleware('crm.permission:crm.view');
        Route::post('/teams', [CrmTeamController::class, 'store'])->middleware('crm.permission:crm.team.manage');
        Route::get('/teams/{team}', [CrmTeamController::class, 'show'])->middleware('crm.permission:crm.view');
        Route::put('/teams/{team}', [CrmTeamController::class, 'update'])->middleware('crm.permission:crm.team.manage');
        Route::delete('/teams/{team}', [CrmTeamController::class, 'destroy'])->middleware('crm.permission:crm.team.manage');
        Route::get('/teams/{team}/members', [CrmTeamController::class, 'members'])->middleware('crm.permission:crm.view');
        Route::post('/teams/{team}/members', [CrmTeamController::class, 'addMember'])->middleware('crm.permission:crm.team.manage');
        Route::put('/teams/{team}/members/{member}', [CrmTeamController::class, 'updateMember'])->middleware('crm.permission:crm.team.manage');
        Route::delete('/teams/{team}/members/{member}', [CrmTeamController::class, 'removeMember'])->middleware('crm.permission:crm.team.manage');
        Route::post('/teams/{team}/targets', [CrmTeamController::class, 'storeTarget'])->middleware('crm.permission:crm.team.manage');
        Route::get('/teams/{team}/performance', [CrmTeamController::class, 'performance'])->middleware('crm.permission:crm.report.view');
        Route::get('/assignment-rules', [CrmTeamController::class, 'assignmentRules'])->middleware('crm.permission:crm.view');
        Route::post('/assignment-rules', [CrmTeamController::class, 'storeAssignmentRule'])->middleware('crm.permission:crm.team.manage');
        Route::put('/assignment-rules/{rule}', [CrmTeamController::class, 'updateAssignmentRule'])->middleware('crm.permission:crm.team.manage');
        Route::delete('/assignment-rules/{rule}', [CrmTeamController::class, 'destroyAssignmentRule'])->middleware('crm.permission:crm.team.manage');

        // Activities
        Route::get('/activities', [CrmActivityController::class, 'index'])->middleware('crm.permission:crm.view');
        Route::post('/activities', [CrmActivityController::class, 'store'])->middleware('crm.permission:crm.activity.manage');
        Route::put('/activities/{activity}', [CrmActivityController::class, 'update'])->middleware('crm.permission:crm.activity.manage');
        Route::post('/activities/{activity}/complete', [CrmActivityController::class, 'complete'])->middleware('crm.permission:crm.activity.manage');
        Route::post('/activities/{activity}/reschedule', [CrmActivityController::class, 'reschedule'])->middleware('crm.permission:crm.activity.manage');
        Route::delete('/activities/{activity}', [CrmActivityController::class, 'destroy'])->middleware('crm.permission:crm.activity.manage');

        // Communication, Notes, Attachments, Followers, Notifications
        Route::get('/notes', [CrmCommunicationController::class, 'notes'])->middleware('crm.permission:crm.view');
        Route::post('/notes', [CrmCommunicationController::class, 'storeNote'])->middleware('crm.permission:crm.activity.manage');
        Route::get('/attachments', [CrmCommunicationController::class, 'attachments'])->middleware('crm.permission:crm.view');
        Route::post('/attachments', [CrmCommunicationController::class, 'uploadAttachment'])->middleware('crm.permission:crm.activity.manage');
        Route::get('/attachments/{attachment}/download', [CrmCommunicationController::class, 'downloadAttachment'])->middleware('crm.permission:crm.view');
        Route::get('/followers', [CrmCommunicationController::class, 'followers'])->middleware('crm.permission:crm.view');
        Route::post('/followers/toggle', [CrmCommunicationController::class, 'toggleFollower'])->middleware('crm.permission:crm.activity.manage');
        Route::get('/notifications', [CrmCommunicationController::class, 'notifications'])->middleware('crm.permission:crm.view');

        // Configuration & UTM
        Route::get('/configuration', [CrmConfigurationController::class, 'overview'])->middleware('crm.permission:crm.view');
        Route::get('/stages', [CrmConfigurationController::class, 'stages'])->middleware('crm.permission:crm.view');
        Route::post('/stages', [CrmConfigurationController::class, 'storeStage'])->middleware('crm.permission:crm.stage.configure');
        Route::put('/stages/{stage}', [CrmConfigurationController::class, 'updateStage'])->middleware('crm.permission:crm.stage.configure');
        Route::post('/stages/{stage}/teams', [CrmConfigurationController::class, 'attachStageTeam'])->middleware('crm.permission:crm.stage.configure');
        Route::delete('/stages/{stage}/teams/{teamId}', [CrmConfigurationController::class, 'detachStageTeam'])->middleware('crm.permission:crm.stage.configure');
        Route::post('/lost-reasons', [CrmConfigurationController::class, 'storeLostReason'])->middleware('crm.permission:crm.configuration.manage');
        Route::put('/lost-reasons/{reason}', [CrmConfigurationController::class, 'updateLostReason'])->middleware('crm.permission:crm.configuration.manage');
        Route::delete('/lost-reasons/{reason}', [CrmConfigurationController::class, 'destroyLostReason'])->middleware('crm.permission:crm.configuration.manage');
        Route::post('/sources', [CrmConfigurationController::class, 'storeSource'])->middleware('crm.permission:crm.configuration.manage');
        Route::put('/sources/{source}', [CrmConfigurationController::class, 'updateSource'])->middleware('crm.permission:crm.configuration.manage');
        Route::delete('/sources/{source}', [CrmConfigurationController::class, 'destroySource'])->middleware('crm.permission:crm.configuration.manage');
        Route::post('/mediums', [CrmConfigurationController::class, 'storeMedium'])->middleware('crm.permission:crm.configuration.manage');
        Route::put('/mediums/{medium}', [CrmConfigurationController::class, 'updateMedium'])->middleware('crm.permission:crm.configuration.manage');
        Route::delete('/mediums/{medium}', [CrmConfigurationController::class, 'destroyMedium'])->middleware('crm.permission:crm.configuration.manage');
        Route::post('/campaigns', [CrmConfigurationController::class, 'storeCampaign'])->middleware('crm.permission:crm.configuration.manage');
        Route::put('/campaigns/{campaign}', [CrmConfigurationController::class, 'updateCampaign'])->middleware('crm.permission:crm.configuration.manage');
        Route::delete('/campaigns/{campaign}', [CrmConfigurationController::class, 'destroyCampaign'])->middleware('crm.permission:crm.configuration.manage');
        Route::post('/activity-types', [CrmConfigurationController::class, 'storeActivityType'])->middleware('crm.permission:crm.configuration.manage');
        Route::put('/activity-types/{activityType}', [CrmConfigurationController::class, 'updateActivityType'])->middleware('crm.permission:crm.configuration.manage');
        Route::delete('/activity-types/{activityType}', [CrmConfigurationController::class, 'destroyActivityType'])->middleware('crm.permission:crm.configuration.manage');
        Route::post('/tags', [CrmConfigurationController::class, 'storeTag'])->middleware('crm.permission:crm.configuration.manage');
        Route::put('/tags/{tag}', [CrmConfigurationController::class, 'updateTag'])->middleware('crm.permission:crm.configuration.manage');
        Route::delete('/tags/{tag}', [CrmConfigurationController::class, 'destroyTag'])->middleware('crm.permission:crm.configuration.manage');
        Route::get('/audit-logs', [CrmConfigurationController::class, 'auditLogs'])->middleware('crm.permission:crm.configuration.manage');
    });

    // Secured backward-compatible legacy CRM routes
    Route::get('/leads', [CrmLeadController::class, 'index'])->middleware('crm.permission:crm.view');
    Route::post('/leads', [CrmLeadController::class, 'store'])->middleware('crm.permission:crm.lead.create');
    Route::get('/leads/{lead}', [CrmLeadController::class, 'show'])->middleware('crm.permission:crm.view');
    Route::put('/leads/{lead}', [CrmLeadController::class, 'update'])->middleware('crm.permission:crm.lead.edit');
    Route::delete('/leads/{lead}', [CrmLeadController::class, 'destroy'])->middleware('crm.permission:crm.lead.delete');
    Route::post('/leads/{lead}/convert', [CrmLeadController::class, 'convert'])->middleware('crm.permission:crm.lead.convert');
    Route::post('/leads/{lead}/mark-won', [CrmLeadController::class, 'markWon'])->middleware('crm.permission:crm.opportunity.manage');
    Route::post('/leads/{lead}/mark-lost', [CrmLeadController::class, 'markLost'])->middleware('crm.permission:crm.opportunity.manage');
    Route::post('/leads/{lead}/restore', [CrmLeadController::class, 'restore'])->middleware('crm.permission:crm.reopen');

    Route::get('/stages', [CrmConfigurationController::class, 'stages'])->middleware('crm.permission:crm.view');
    Route::get('/teams', [CrmTeamController::class, 'index'])->middleware('crm.permission:crm.view');
    Route::get('/activities', [CrmActivityController::class, 'index'])->middleware('crm.permission:crm.view');
    Route::post('/activities', [CrmActivityController::class, 'store'])->middleware('crm.permission:crm.activity.manage');

    Route::middleware('crm.permission:crm.view')->group(function (): void {
        Route::get('/lost-reasons', [CrmLostReasonController::class, 'index']);
        Route::get('/lost-reasons/{lost_reason}', [CrmLostReasonController::class, 'show']);
        Route::get('/recurring-plans', [CrmRecurringPlanController::class, 'index']);
        Route::get('/recurring-plans/{recurring_plan}', [CrmRecurringPlanController::class, 'show']);
        Route::get('/tags', [CrmTagController::class, 'index']);
        Route::get('/tags/{tag}', [CrmTagController::class, 'show']);
        Route::get('/settings', [CrmSettingController::class, 'index']);
        Route::get('/settings/{id}', [CrmSettingController::class, 'show']);
        Route::get('/scoring-frequencies', [CrmScoringFrequencyController::class, 'index']);
        Route::get('/scoring-fields', [CrmScoringFieldController::class, 'index']);
    });
    Route::middleware('crm.permission:crm.configuration.manage')->group(function (): void {
        Route::post('/settings', [CrmSettingController::class, 'store']);
        Route::put('/settings/{id}', [CrmSettingController::class, 'update']);
        Route::post('/scoring-frequencies', [CrmScoringFrequencyController::class, 'store']);
        Route::post('/scoring-fields', [CrmScoringFieldController::class, 'store']);
    });
});
