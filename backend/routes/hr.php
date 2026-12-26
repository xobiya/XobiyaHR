<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Hr\HrOverviewController;
use App\Http\Controllers\Api\Hr\HrOrganizationController;
use App\Http\Controllers\Api\Hr\HrEmployeeController;
use App\Http\Controllers\Api\Hr\HrRecruitmentController;
use App\Http\Controllers\Api\Hr\HrAttendanceController;
use App\Http\Controllers\Api\Hr\HrLeaveController;
use App\Http\Controllers\Api\Hr\HrContractController;
use App\Http\Controllers\Api\Hr\HrPayrollController;
use App\Http\Controllers\Api\Hr\HrExpenseController;
use App\Http\Controllers\Api\Hr\HrAppraisalController;
use App\Http\Controllers\Api\Hr\HrTrainingController;
use App\Http\Controllers\Api\Hr\HrReportController;

/* Public device ingestion endpoint (authenticated by scoped device token). */
Route::post('/hr/attendance/ingest', [HrAttendanceController::class, 'ingest']);

Route::middleware('auth:sanctum')->prefix('hr')->group(function () {
    // Overview, notifications, audit
    Route::get('/me', [HrOverviewController::class, 'me']);
    Route::get('/overview', [HrOverviewController::class, 'overview']);
    Route::get('/audit-logs', [HrOverviewController::class, 'auditLogs']);
    Route::get('/notifications', [HrOverviewController::class, 'notifications']);
    Route::get('/notifications/unread-count', [HrOverviewController::class, 'unreadCount']);
    Route::put('/notifications/read-all', [HrOverviewController::class, 'markAllRead']);
    Route::put('/notifications/{id}/read', [HrOverviewController::class, 'markRead']);

    // Organization
    Route::get('/departments', [HrOrganizationController::class, 'departments'])->middleware('hr.permission:employee.view');
    Route::post('/departments', [HrOrganizationController::class, 'storeDepartment'])->middleware('hr.permission:employee.manage');
    Route::put('/departments/{id}', [HrOrganizationController::class, 'updateDepartment'])->middleware('hr.permission:employee.manage');
    Route::delete('/departments/{id}', [HrOrganizationController::class, 'deleteDepartment'])->middleware('hr.permission:employee.manage');
    Route::get('/job-positions', [HrOrganizationController::class, 'positions'])->middleware('hr.permission:employee.view');
    Route::post('/job-positions', [HrOrganizationController::class, 'storePosition'])->middleware('hr.permission:employee.manage');
    Route::put('/job-positions/{id}', [HrOrganizationController::class, 'updatePosition'])->middleware('hr.permission:employee.manage');
    Route::delete('/job-positions/{id}', [HrOrganizationController::class, 'deletePosition'])->middleware('hr.permission:employee.manage');
    Route::get('/work-schedules', [HrOrganizationController::class, 'schedules'])->middleware('hr.permission:employee.view');
    Route::post('/work-schedules', [HrOrganizationController::class, 'storeSchedule'])->middleware('hr.permission:employee.manage');
    Route::put('/work-schedules/{id}', [HrOrganizationController::class, 'updateSchedule'])->middleware('hr.permission:employee.manage');
    Route::delete('/work-schedules/{id}', [HrOrganizationController::class, 'deleteSchedule'])->middleware('hr.permission:employee.manage');
    Route::get('/public-holidays', [HrOrganizationController::class, 'holidays'])->middleware('hr.permission:employee.view');
    Route::post('/public-holidays', [HrOrganizationController::class, 'storeHoliday'])->middleware('hr.permission:employee.manage');
    Route::delete('/public-holidays/{id}', [HrOrganizationController::class, 'deleteHoliday'])->middleware('hr.permission:employee.manage');
    Route::get('/org-chart', [HrOrganizationController::class, 'orgChart'])->middleware('hr.permission:employee.view');

    // Employees
    Route::get('/employees', [HrEmployeeController::class, 'index'])->middleware('hr.permission:employee.view|employee.self');
    Route::post('/employees', [HrEmployeeController::class, 'store'])->middleware('hr.permission:employee.manage');
    Route::get('/employees/{id}', [HrEmployeeController::class, 'show'])->middleware('hr.permission:employee.view|employee.self');
    Route::put('/employees/{id}', [HrEmployeeController::class, 'update'])->middleware('hr.permission:employee.manage');
    Route::delete('/employees/{id}', [HrEmployeeController::class, 'destroy'])->middleware('hr.permission:employee.manage');
    Route::post('/employees/{id}/transition', [HrEmployeeController::class, 'transition'])->middleware('hr.permission:employee.manage');
    Route::get('/employees/{id}/documents', [HrEmployeeController::class, 'documents'])->middleware('hr.permission:employee.view|employee.self');
    Route::post('/employees/{id}/documents', [HrEmployeeController::class, 'uploadDocument'])->middleware('hr.permission:document.upload');
    Route::delete('/documents/{id}', [HrEmployeeController::class, 'deleteDocument'])->middleware('hr.permission:document.upload');
    Route::get('/attachments/{id}/download', [HrEmployeeController::class, 'downloadAttachment'])->middleware('hr.permission:document.download|expense.submit');

    // Recruitment
    Route::get('/stages', [HrRecruitmentController::class, 'stages'])->middleware('hr.permission:recruitment.manage');
    Route::post('/stages', [HrRecruitmentController::class, 'storeStage'])->middleware('hr.permission:recruitment.manage');
    Route::put('/stages/{id}', [HrRecruitmentController::class, 'updateStage'])->middleware('hr.permission:recruitment.manage');
    Route::delete('/stages/{id}', [HrRecruitmentController::class, 'deleteStage'])->middleware('hr.permission:recruitment.manage');
    Route::get('/requisitions', [HrRecruitmentController::class, 'requisitions'])->middleware('hr.permission:recruitment.manage');
    Route::post('/requisitions', [HrRecruitmentController::class, 'storeRequisition'])->middleware('hr.permission:recruitment.manage');
    Route::put('/requisitions/{id}', [HrRecruitmentController::class, 'updateRequisition'])->middleware('hr.permission:recruitment.manage');
    Route::delete('/requisitions/{id}', [HrRecruitmentController::class, 'deleteRequisition'])->middleware('hr.permission:recruitment.manage');
    Route::post('/requisitions/{id}/action', [HrRecruitmentController::class, 'requisitionAction'])->middleware('hr.permission:recruitment.manage');
    Route::get('/applicants', [HrRecruitmentController::class, 'applicants'])->middleware('hr.permission:recruitment.manage');
    Route::post('/applicants', [HrRecruitmentController::class, 'storeApplicant'])->middleware('hr.permission:recruitment.manage');
    Route::get('/applicants/{id}', [HrRecruitmentController::class, 'showApplicant'])->middleware('hr.permission:recruitment.manage');
    Route::put('/applicants/{id}', [HrRecruitmentController::class, 'updateApplicant'])->middleware('hr.permission:recruitment.manage');
    Route::delete('/applicants/{id}', [HrRecruitmentController::class, 'deleteApplicant'])->middleware('hr.permission:recruitment.manage');
    Route::post('/applicants/{id}/convert', [HrRecruitmentController::class, 'convertApplicant'])->middleware('hr.permission:recruitment.manage');
    Route::get('/interviews', [HrRecruitmentController::class, 'interviews'])->middleware('hr.permission:recruitment.manage');
    Route::post('/interviews', [HrRecruitmentController::class, 'storeInterview'])->middleware('hr.permission:recruitment.manage');
    Route::put('/interviews/{id}', [HrRecruitmentController::class, 'updateInterview'])->middleware('hr.permission:recruitment.manage');
    Route::get('/offers', [HrRecruitmentController::class, 'offers'])->middleware('hr.permission:recruitment.manage');
    Route::post('/offers', [HrRecruitmentController::class, 'storeOffer'])->middleware('hr.permission:recruitment.manage');
    Route::post('/offers/{id}/action', [HrRecruitmentController::class, 'offerAction'])->middleware('hr.permission:recruitment.manage');

    // Attendance
    Route::get('/attendance-policies', [HrAttendanceController::class, 'policies'])->middleware('hr.permission:attendance.manage');
    Route::post('/attendance-policies', [HrAttendanceController::class, 'storePolicy'])->middleware('hr.permission:attendance.manage');
    Route::put('/attendance-policies/{id}', [HrAttendanceController::class, 'updatePolicy'])->middleware('hr.permission:attendance.manage');
    Route::delete('/attendance-policies/{id}', [HrAttendanceController::class, 'deletePolicy'])->middleware('hr.permission:attendance.manage');
    Route::get('/attendance', [HrAttendanceController::class, 'index'])->middleware('hr.permission:attendance.self');
    Route::post('/attendance', [HrAttendanceController::class, 'store'])->middleware('hr.permission:attendance.manage');
    Route::post('/attendance/check-in', [HrAttendanceController::class, 'checkIn'])->middleware('hr.permission:attendance.self');
    Route::post('/attendance/check-out', [HrAttendanceController::class, 'checkOut'])->middleware('hr.permission:attendance.self');
    Route::get('/attendance/report', [HrAttendanceController::class, 'report'])->middleware('hr.permission:report.view');
    Route::get('/attendance/corrections', [HrAttendanceController::class, 'corrections'])->middleware('hr.permission:attendance.self');
    Route::post('/attendance/corrections', [HrAttendanceController::class, 'storeCorrection'])->middleware('hr.permission:attendance.self');
    Route::post('/attendance/corrections/{id}/action', [HrAttendanceController::class, 'correctionAction'])->middleware('hr.permission:attendance.manage');
    Route::get('/overtime', [HrAttendanceController::class, 'overtime'])->middleware('hr.permission:attendance.self');
    Route::post('/overtime', [HrAttendanceController::class, 'storeOvertime'])->middleware('hr.permission:attendance.manage');
    Route::post('/overtime/{id}/action', [HrAttendanceController::class, 'overtimeAction'])->middleware('hr.permission:attendance.manage');
    Route::get('/attendance-devices', [HrAttendanceController::class, 'devices'])->middleware('hr.permission:attendance.manage');
    Route::post('/attendance-devices', [HrAttendanceController::class, 'storeDevice'])->middleware('hr.permission:attendance.manage');
    Route::delete('/attendance-devices/{id}', [HrAttendanceController::class, 'deleteDevice'])->middleware('hr.permission:attendance.manage');

    // Time off
    Route::get('/leave-types', [HrLeaveController::class, 'leaveTypes'])->middleware('hr.permission:leave.request');
    Route::post('/leave-types', [HrLeaveController::class, 'storeLeaveType'])->middleware('hr.permission:config.manage');
    Route::put('/leave-types/{id}', [HrLeaveController::class, 'updateLeaveType'])->middleware('hr.permission:config.manage');
    Route::delete('/leave-types/{id}', [HrLeaveController::class, 'deleteLeaveType'])->middleware('hr.permission:config.manage');
    Route::get('/leave-allocations', [HrLeaveController::class, 'allocations'])->middleware('hr.permission:leave.manage');
    Route::post('/leave-allocations', [HrLeaveController::class, 'storeAllocation'])->middleware('hr.permission:leave.manage');
    Route::post('/leave-allocations/{id}/action', [HrLeaveController::class, 'allocationAction'])->middleware('hr.permission:leave.manage');
    Route::get('/leave-requests', [HrLeaveController::class, 'requests'])->middleware('hr.permission:leave.request');
    Route::post('/leave-requests', [HrLeaveController::class, 'storeRequest'])->middleware('hr.permission:leave.request');
    Route::post('/leave-requests/{id}/action', [HrLeaveController::class, 'requestAction'])->middleware('hr.permission:leave.request');
    Route::get('/leave-balances', [HrLeaveController::class, 'balances'])->middleware('hr.permission:leave.request');
    Route::get('/leave-ledger', [HrLeaveController::class, 'ledger'])->middleware('hr.permission:leave.request');
    Route::get('/leave-calendar', [HrLeaveController::class, 'calendar'])->middleware('hr.permission:leave.request');

    // Contracts
    Route::get('/contract-types', [HrContractController::class, 'types'])->middleware('hr.permission:contract.view');
    Route::post('/contract-types', [HrContractController::class, 'storeType'])->middleware('hr.permission:config.manage');
    Route::put('/contract-types/{id}', [HrContractController::class, 'updateType'])->middleware('hr.permission:config.manage');
    Route::delete('/contract-types/{id}', [HrContractController::class, 'deleteType'])->middleware('hr.permission:config.manage');
    Route::get('/contracts', [HrContractController::class, 'index'])->middleware('hr.permission:contract.view');
    Route::post('/contracts', [HrContractController::class, 'store'])->middleware('hr.permission:contract.manage');
    Route::get('/contracts/{id}', [HrContractController::class, 'show'])->middleware('hr.permission:contract.view');
    Route::put('/contracts/{id}', [HrContractController::class, 'update'])->middleware('hr.permission:contract.manage');
    Route::delete('/contracts/{id}', [HrContractController::class, 'destroy'])->middleware('hr.permission:contract.manage');
    Route::post('/contracts/{id}/action', [HrContractController::class, 'action'])->middleware('hr.permission:contract.manage');
    Route::post('/contracts/{id}/renew', [HrContractController::class, 'renew'])->middleware('hr.permission:contract.manage');

    // Payroll
    Route::get('/salary-structures', [HrPayrollController::class, 'structures'])->middleware('hr.permission:payroll.manage');
    Route::post('/salary-structures', [HrPayrollController::class, 'storeStructure'])->middleware('hr.permission:payroll.configure');
    Route::put('/salary-structures/{id}', [HrPayrollController::class, 'updateStructure'])->middleware('hr.permission:config.manage|payroll.configure');
    Route::delete('/salary-structures/{id}', [HrPayrollController::class, 'deleteStructure'])->middleware('hr.permission:config.manage|payroll.configure');
    Route::get('/salary-components', [HrPayrollController::class, 'components'])->middleware('hr.permission:payroll.manage');
    Route::post('/salary-components', [HrPayrollController::class, 'storeComponent'])->middleware('hr.permission:config.manage|payroll.configure');
    Route::put('/salary-components/{id}', [HrPayrollController::class, 'updateComponent'])->middleware('hr.permission:config.manage|payroll.configure');
    Route::delete('/salary-components/{id}', [HrPayrollController::class, 'deleteComponent'])->middleware('hr.permission:config.manage|payroll.configure');
    Route::get('/statutory-rules', [HrPayrollController::class, 'statutoryRules'])->middleware('hr.permission:payroll.manage');
    Route::post('/statutory-rules', [HrPayrollController::class, 'storeStatutoryRule'])->middleware('hr.permission:config.manage|payroll.configure');
    Route::put('/statutory-rules/{id}', [HrPayrollController::class, 'updateStatutoryRule'])->middleware('hr.permission:config.manage|payroll.configure');
    Route::delete('/statutory-rules/{id}', [HrPayrollController::class, 'deleteStatutoryRule'])->middleware('hr.permission:config.manage|payroll.configure');
    Route::get('/payroll-periods', [HrPayrollController::class, 'periods'])->middleware('hr.permission:payroll.manage');
    Route::post('/payroll-periods', [HrPayrollController::class, 'storePeriod'])->middleware('hr.permission:payroll.manage');
    Route::put('/payroll-periods/{id}', [HrPayrollController::class, 'updatePeriod'])->middleware('hr.permission:payroll.manage');
    Route::delete('/payroll-periods/{id}', [HrPayrollController::class, 'deletePeriod'])->middleware('hr.permission:payroll.manage');
    Route::post('/payroll-periods/{id}/action', [HrPayrollController::class, 'periodAction'])->middleware('hr.permission:payroll.manage');
    Route::get('/payroll-batches', [HrPayrollController::class, 'batches'])->middleware('hr.permission:payroll.manage');
    Route::post('/payroll-batches', [HrPayrollController::class, 'storeBatch'])->middleware('hr.permission:payroll.manage');
    Route::post('/payroll-batches/{id}/calculate', [HrPayrollController::class, 'calculateBatch'])->middleware('hr.permission:payroll.manage');
    Route::get('/payslips', [HrPayrollController::class, 'payslips'])->middleware('hr.permission:payslip.self');
    Route::post('/payslips', [HrPayrollController::class, 'storePayslip'])->middleware('hr.permission:payroll.manage');
    Route::get('/payslips/{id}', [HrPayrollController::class, 'showPayslip'])->middleware('hr.permission:payslip.self');
    Route::post('/payslips/{id}/recalculate', [HrPayrollController::class, 'recalculatePayslip'])->middleware('hr.permission:payroll.manage');
    Route::post('/payslips/{id}/action', [HrPayrollController::class, 'payslipAction'])->middleware('hr.permission:payroll.manage');
    Route::get('/payroll/summary', [HrPayrollController::class, 'summary'])->middleware('hr.permission:report.view');

    // Expenses
    Route::get('/expense-categories', [HrExpenseController::class, 'categories'])->middleware('hr.permission:expense.submit');
    Route::post('/expense-categories', [HrExpenseController::class, 'storeCategory'])->middleware('hr.permission:config.manage');
    Route::put('/expense-categories/{id}', [HrExpenseController::class, 'updateCategory'])->middleware('hr.permission:config.manage');
    Route::delete('/expense-categories/{id}', [HrExpenseController::class, 'deleteCategory'])->middleware('hr.permission:config.manage');
    Route::get('/expenses', [HrExpenseController::class, 'index'])->middleware('hr.permission:expense.submit');
    Route::post('/expenses', [HrExpenseController::class, 'store'])->middleware('hr.permission:expense.submit');
    Route::get('/expenses/{id}', [HrExpenseController::class, 'show'])->middleware('hr.permission:expense.submit');
    Route::put('/expenses/{id}', [HrExpenseController::class, 'update'])->middleware('hr.permission:expense.submit');
    Route::delete('/expenses/{id}', [HrExpenseController::class, 'destroy'])->middleware('hr.permission:expense.submit');
    Route::post('/expenses/{id}/action', [HrExpenseController::class, 'action'])->middleware('hr.permission:expense.submit');
    Route::get('/expenses-report', [HrExpenseController::class, 'report'])->middleware('hr.permission:report.view');

    // Appraisals
    Route::get('/appraisal-cycles', [HrAppraisalController::class, 'cycles'])->middleware('hr.permission:appraisal.self');
    Route::post('/appraisal-cycles', [HrAppraisalController::class, 'storeCycle'])->middleware('hr.permission:appraisal.manage');
    Route::put('/appraisal-cycles/{id}', [HrAppraisalController::class, 'updateCycle'])->middleware('hr.permission:appraisal.manage');
    Route::delete('/appraisal-cycles/{id}', [HrAppraisalController::class, 'deleteCycle'])->middleware('hr.permission:appraisal.manage');
    Route::post('/appraisal-cycles/{id}/action', [HrAppraisalController::class, 'cycleAction'])->middleware('hr.permission:appraisal.manage');
    Route::get('/appraisal-templates', [HrAppraisalController::class, 'templates'])->middleware('hr.permission:appraisal.self');
    Route::post('/appraisal-templates', [HrAppraisalController::class, 'storeTemplate'])->middleware('hr.permission:appraisal.manage');
    Route::put('/appraisal-templates/{id}', [HrAppraisalController::class, 'updateTemplate'])->middleware('hr.permission:appraisal.manage');
    Route::delete('/appraisal-templates/{id}', [HrAppraisalController::class, 'deleteTemplate'])->middleware('hr.permission:appraisal.manage');
    Route::get('/goals', [HrAppraisalController::class, 'goals'])->middleware('hr.permission:appraisal.self');
    Route::post('/goals', [HrAppraisalController::class, 'storeGoal'])->middleware('hr.permission:appraisal.self');
    Route::put('/goals/{id}', [HrAppraisalController::class, 'updateGoal'])->middleware('hr.permission:appraisal.self');
    Route::delete('/goals/{id}', [HrAppraisalController::class, 'deleteGoal'])->middleware('hr.permission:appraisal.self');
    Route::post('/goals/{id}/action', [HrAppraisalController::class, 'goalAction'])->middleware('hr.permission:appraisal.self');
    Route::get('/appraisals', [HrAppraisalController::class, 'appraisals'])->middleware('hr.permission:appraisal.self');
    Route::post('/appraisals', [HrAppraisalController::class, 'storeAppraisal'])->middleware('hr.permission:appraisal.manage');
    Route::get('/appraisals/{id}', [HrAppraisalController::class, 'showAppraisal'])->middleware('hr.permission:appraisal.self');
    Route::post('/appraisals/{id}/self-review', [HrAppraisalController::class, 'selfReview'])->middleware('hr.permission:appraisal.self');
    Route::post('/appraisals/{id}/manager-review', [HrAppraisalController::class, 'managerReview'])->middleware('hr.permission:appraisal.self');
    Route::post('/appraisals/{id}/finalize', [HrAppraisalController::class, 'finalizeAppraisal'])->middleware('hr.permission:appraisal.manage');

    // Skills & training
    Route::get('/skills', [HrTrainingController::class, 'skills'])->middleware('hr.permission:training.self');
    Route::post('/skills', [HrTrainingController::class, 'storeSkill'])->middleware('hr.permission:training.manage');
    Route::put('/skills/{id}', [HrTrainingController::class, 'updateSkill'])->middleware('hr.permission:training.manage');
    Route::delete('/skills/{id}', [HrTrainingController::class, 'deleteSkill'])->middleware('hr.permission:training.manage');
    Route::get('/employee-skills', [HrTrainingController::class, 'employeeSkills'])->middleware('hr.permission:training.self');
    Route::post('/employee-skills', [HrTrainingController::class, 'storeEmployeeSkill'])->middleware('hr.permission:training.manage');
    Route::put('/employee-skills/{id}', [HrTrainingController::class, 'updateEmployeeSkill'])->middleware('hr.permission:training.manage');
    Route::delete('/employee-skills/{id}', [HrTrainingController::class, 'deleteEmployeeSkill'])->middleware('hr.permission:training.manage');
    Route::get('/certifications', [HrTrainingController::class, 'certifications'])->middleware('hr.permission:training.self');
    Route::post('/certifications', [HrTrainingController::class, 'storeCertification'])->middleware('hr.permission:training.manage');
    Route::put('/certifications/{id}', [HrTrainingController::class, 'updateCertification'])->middleware('hr.permission:training.manage');
    Route::delete('/certifications/{id}', [HrTrainingController::class, 'deleteCertification'])->middleware('hr.permission:training.manage');
    Route::get('/training-programs', [HrTrainingController::class, 'programs'])->middleware('hr.permission:training.self');
    Route::post('/training-programs', [HrTrainingController::class, 'storeProgram'])->middleware('hr.permission:training.manage');
    Route::put('/training-programs/{id}', [HrTrainingController::class, 'updateProgram'])->middleware('hr.permission:training.manage');
    Route::delete('/training-programs/{id}', [HrTrainingController::class, 'deleteProgram'])->middleware('hr.permission:training.manage');
    Route::post('/training-programs/{id}/action', [HrTrainingController::class, 'programAction'])->middleware('hr.permission:training.manage');
    Route::get('/training-enrollments', [HrTrainingController::class, 'enrollments'])->middleware('hr.permission:training.self');
    Route::post('/training-enrollments', [HrTrainingController::class, 'storeEnrollment'])->middleware('hr.permission:training.self');
    Route::post('/training-enrollments/{id}/action', [HrTrainingController::class, 'enrollmentAction'])->middleware('hr.permission:training.self');

    // Reports
    Route::get('/reports/summary', [HrReportController::class, 'summary'])->middleware('hr.permission:report.view');
    Route::get('/reports/{type}', [HrReportController::class, 'show'])->middleware('hr.permission:report.view');
});

