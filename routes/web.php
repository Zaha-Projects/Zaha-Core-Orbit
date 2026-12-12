<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UserDirectoryController;
use App\Http\Controllers\Roles\FinanceOfficer\DashboardController as FinanceOfficerDashboardController;
use App\Http\Controllers\Roles\MaintenanceOfficer\DashboardController as MaintenanceOfficerDashboardController;
use App\Http\Controllers\Web\Access\RolesController as SuperAdminRolesManagementController;
use App\Http\Controllers\Web\Access\UsersController as SuperAdminUsersManagementController;
use App\Http\Controllers\Web\Access\ApprovalsController as SuperAdminApprovalsController;
use App\Http\Controllers\Web\Access\WorkflowsController as SuperAdminWorkflowsController;
use App\Http\Controllers\Roles\SuperAdmin\ReportsController as SuperAdminReportsController;
use App\Http\Controllers\Roles\SuperAdmin\SiteSettingsController as SuperAdminSiteSettingsController;
use App\Http\Controllers\Roles\SuperAdmin\RamadanReferenceDataController;
use App\Http\Controllers\Roles\SuperAdmin\RelationsReferenceDataController;
use App\Modules\Events\Http\Controllers\Admin\RamadanAdminController;
use App\Modules\Events\Http\Controllers\Admin\RamadanPeriodController;
use App\Modules\Events\Http\Controllers\Admin\RamadanGuidanceAdminController;
use App\Modules\Events\Http\Controllers\Admin\MobilizationMethodController;
use App\Modules\Events\Http\Controllers\Admin\RamadanDashboardSettingController;
use App\Http\Controllers\Roles\SuperAdmin\EvaluationAssignmentsController as SuperAdminEvaluationAssignmentsController;
use App\Http\Controllers\Web\Access\BranchesController as SuperAdminBranchesManagementController;
use App\Http\Controllers\Roles\TransportOfficer\DashboardController as TransportOfficerDashboardController;
use App\Http\Controllers\Web\Agenda\AgendaEventsController as RelationsAgendaEventsController;
use App\Http\Controllers\Web\Agenda\AgendaApprovalsController as RelationsAgendaApprovalsController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivitiesBrowseController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityCalendarController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityFeedbackController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityLifecycleController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityPlanningController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityReportsController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityTrashController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityWorkspaceController;
use App\Http\Controllers\Web\MonthlyActivities\EventLookupsController;
use App\Http\Controllers\Web\MonthlyActivities\WorkshopsRequestsController;
use App\Http\Controllers\Web\MonthlyActivities\CommunicationsRequestsController;
use App\Http\Controllers\Roles\Programs\MonthlyActivitySuppliesController as ProgramsMonthlyActivitySuppliesController;
use App\Http\Controllers\Roles\Programs\MonthlyActivityTeamController as ProgramsMonthlyActivityTeamController;
use App\Http\Controllers\Roles\Programs\MonthlyActivityAttachmentsController as ProgramsMonthlyActivityAttachmentsController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityApprovalDecisionController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityApprovalQueueController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityChangeRequestDecisionController;
use App\Modules\Events\Http\Controllers\MonthlyActivities\MonthlyActivityPostExecutionDecisionController;
use App\Http\Controllers\Web\Finance\DonationsController as FinanceDonationsCashController;
use App\Http\Controllers\Web\Finance\BookingsController as FinanceBookingsController;
use App\Http\Controllers\Web\Finance\ZahaTimeController as FinanceZahaTimeBookingsController;
use App\Http\Controllers\Web\Finance\PaymentsController as FinancePaymentsController;
use App\Http\Controllers\Web\Maintenance\MaintenanceRequestsController as MaintenanceRequestsController;
use App\Http\Controllers\Roles\Maintenance\MaintenanceWorkDetailsController as MaintenanceWorkDetailsController;
use App\Http\Controllers\Roles\Maintenance\MaintenanceAttachmentsController as MaintenanceAttachmentsController;
use App\Http\Controllers\Web\Maintenance\MaintenanceApprovalsController as MaintenanceApprovalsController;
use App\Http\Controllers\Web\Transport\VehiclesController as TransportVehiclesController;
use App\Http\Controllers\Web\Transport\DriversController as TransportDriversController;
use App\Http\Controllers\Web\Transport\TripsController as TransportTripsController;
use App\Http\Controllers\Web\Transport\MovementsController as TransportMovementsController;
use App\Http\Controllers\Roles\Transport\TripSegmentsController as TransportTripSegmentsController;
use App\Http\Controllers\Roles\Transport\TripRoundsController as TransportTripRoundsController;
use App\Http\Controllers\Roles\Transport\TransportRequestsController as TransportTransportRequestsController;
use App\Http\Controllers\Web\Reports\ReportsController as ReportsController;
use App\Http\Controllers\Web\Reports\FinanceReportsController as FinanceReportsController;
use App\Http\Controllers\Web\Reports\MaintenanceReportsController as MaintenanceReportsController;
use App\Http\Controllers\Web\Reports\TransportReportsController as TransportReportsController;
use App\Http\Controllers\Web\Reports\MonthlyKpisController as MonthlyKpisController;
use App\Http\Controllers\Roles\Staff\StaffAgendaController as StaffAgendaController;
use App\Http\Controllers\Roles\Staff\StaffMonthlyActivitiesController as StaffMonthlyActivitiesController;
use App\Http\Controllers\Web\Kpi\KpiDashboardController;
use App\Http\Controllers\Web\Kpi\KpiGuideController;
use App\Http\Controllers\Web\Kpi\KpiUserController;
use App\Http\Controllers\Web\Enterprise\NotificationsController;
use App\Http\Controllers\Web\Enterprise\ArchiveController;
use App\Http\Controllers\Web\WorkflowAutoApprovalPreferenceController;
use App\Http\Controllers\Web\Evaluation\ActivityEvaluationsController;
use App\Modules\Evaluation\Http\Controllers\BranchScorecardController;
use App\Modules\Evaluation\Http\Controllers\PreEvaluationController;
use App\Http\Controllers\Web\Evaluation\EvaluationDashboardController;
use App\Http\Controllers\Web\Evaluation\EvaluationFormsController;
use App\Http\Controllers\Roles\FollowupOfficer\FollowupWorkspaceController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanIftarController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanGuidanceController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanIftarSubmissionController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanIftarApprovalQueueController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanIftarApprovalDecisionController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanIftarExecutionController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanIftarWorkspaceController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanIftarMonitoringController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanMonitoringReviewController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanIftarClosureController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanIftarChangeRequestController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanIftarChangeRequestReviewController;
use App\Modules\Events\Http\Controllers\Ramadan\RamadanReferenceController;
use App\Modules\Events\Http\Controllers\Bazaar\BazaarController;
use App\Http\Controllers\SiteRoleGuideController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});


Route::post('/ui/theme/{theme}', function (string $theme) {
    abort_unless(in_array($theme, ['light', 'dark'], true), 404);
    session(['ui.theme' => $theme]);

    return back();
})->name('ui.theme');

Route::post('/ui/locale/{locale}', function (string $locale) {
    abort_unless(in_array($locale, ['ar', 'en'], true), 404);
    session(['ui.locale' => $locale]);
    app()->setLocale($locale);

    return back();
})->name('ui.locale');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard/site-guide', SiteRoleGuideController::class)->name('site-guide.index');
    Route::prefix('dashboard/followup')->middleware('role:followup_officer|evaluation_officer')->name('followup.')->group(function () {
        Route::get('/', [FollowupWorkspaceController::class, 'dashboard'])->middleware('permission:followup.dashboard.view')->name('dashboard');
        Route::get('/monthly-plans', [MonthlyActivitiesBrowseController::class, 'index'])->middleware('permission:followup.monthly_plans.view')->name('monthly-plans');
        Route::get('/monthly-plans/{monthlyActivity}', [FollowupWorkspaceController::class, 'showPlan'])->middleware('permission:followup.monthly_plans.view')->name('monthly-plans.show');
        Route::get('/awaiting-evaluation', [FollowupWorkspaceController::class, 'awaitingEvaluation'])->middleware('permission:followup.post_execution.view')->name('awaiting-evaluation');
        Route::get('/evaluations', [FollowupWorkspaceController::class, 'evaluations'])->middleware('permission:followup.evaluations.view')->name('evaluations.index');
    });
    Route::get('/dashboard/evaluation-workflow', EvaluationDashboardController::class)->middleware('permission:evaluation.view_branch|evaluation.view_all')->name('evaluations.dashboard');
    Route::get('/dashboard/evaluations', [ActivityEvaluationsController::class, 'index'])->middleware('permission:evaluation.view_branch|evaluation.view_all')->name('evaluations.index');
    Route::get('/dashboard/evaluations/activities/{monthlyActivity}/verification', [ActivityEvaluationsController::class, 'review'])->name('evaluations.verification.review');
    Route::put('/dashboard/evaluations/activities/{monthlyActivity}/verification', [ActivityEvaluationsController::class, 'verify'])->name('evaluations.verification.update');
    Route::get('/dashboard/evaluations/activities/{monthlyActivity}/create', [ActivityEvaluationsController::class, 'create'])->name('evaluations.create');
    Route::post('/dashboard/evaluations/activities/{monthlyActivity}', [ActivityEvaluationsController::class, 'store'])->name('evaluations.store');
    Route::get('/dashboard/evaluations/{activityEvaluation}', [ActivityEvaluationsController::class, 'show'])->name('evaluations.show');
    Route::patch('/dashboard/evaluations/{activityEvaluation}/visibility', [ActivityEvaluationsController::class, 'updateVisibility'])->name('evaluations.visibility.update');
    Route::get('/dashboard/branch-scorecard', [BranchScorecardController::class, 'index'])->middleware('permission:evaluation.scorecard.view')->name('evaluations.scorecard.index');
    Route::get('/dashboard/branch-scorecard/{branch}', [BranchScorecardController::class, 'show'])->middleware('permission:evaluation.scorecard.view')->name('evaluations.scorecard.show');
    Route::prefix('dashboard/pre-evaluations')->name('evaluations.pre.')->group(function () {
        Route::get('/', [PreEvaluationController::class, 'index'])->middleware('permission:evaluation.pre.submit|evaluation.view_all')->name('index');
        Route::get('/activities/{monthlyActivity}/create', [PreEvaluationController::class, 'create'])->middleware('permission:evaluation.pre.submit')->name('create');
        Route::post('/activities/{monthlyActivity}', [PreEvaluationController::class, 'store'])->middleware('permission:evaluation.pre.submit')->name('store');
        Route::get('/{preEvaluation}', [PreEvaluationController::class, 'show'])->middleware('permission:evaluation.pre.submit|evaluation.view_all')->name('show');
    });
    Route::get('/dashboard/evaluation-forms', [EvaluationFormsController::class, 'index'])->middleware('permission:evaluation.forms.manage')->name('evaluation.forms.index');
    Route::post('/dashboard/evaluation-forms', [EvaluationFormsController::class, 'store'])->middleware('permission:evaluation.forms.manage')->name('evaluation.forms.store');
    Route::put('/dashboard/evaluation-forms/{evaluationForm}', [EvaluationFormsController::class, 'update'])->middleware('permission:evaluation.forms.manage')->name('evaluation.forms.update');
    Route::post('/dashboard/evaluation-forms/{evaluationForm}/questions', [EvaluationFormsController::class, 'storeQuestion'])->middleware('permission:evaluation.questions.manage')->name('evaluation.forms.questions.store');
    Route::put('/dashboard/evaluation-questions/{evaluationQuestion}', [EvaluationFormsController::class, 'updateQuestion'])->middleware('permission:evaluation.questions.manage')->name('evaluation.questions.update');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::patch('/workflow-auto-approval-preference', [WorkflowAutoApprovalPreferenceController::class, 'update'])->name('workflow_auto_approval.update');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    // My Profile → الأداء: own action reports and own CSV (no kpi.view needed; self only).
    Route::get('/profile/performance/actions/{action}', [KpiUserController::class, 'selfActions'])->where('action', '[a-z_]+')->name('profile.performance.actions');
    Route::get('/profile/performance/actions/{action}/export', [KpiUserController::class, 'selfActionsExport'])->where('action', '[a-z_]+')->name('profile.performance.actions.export');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/email-editing', [ProfileController::class, 'updateEmailEditing'])->middleware('role_or_permission:super_admin|users.manage')->name('profile.email_editing.update');
    Route::get('/directory/users', [UserDirectoryController::class, 'index'])->name('directory.users.index');
    Route::redirect('/dashboard/admin', '/dashboard')->name('role.super_admin.dashboard'); // Phase 2: retired orphan launcher dashboard
    Route::get('/dashboard/admin/reports', [SuperAdminReportsController::class, 'index'])->middleware('role:super_admin')->name('role.super_admin.reports');
    Route::get('/dashboard/admin/site-settings', [SuperAdminSiteSettingsController::class, 'index'])->middleware('role:super_admin')->name('role.super_admin.site_settings.index');
    Route::put('/dashboard/admin/site-settings', [SuperAdminSiteSettingsController::class, 'update'])->middleware('role:super_admin')->name('role.super_admin.site_settings.update');
    Route::prefix('/dashboard/events/ramadan/admin')->name('events.ramadan.admin.')->middleware('role:super_admin')->group(function () {
        Route::get('/', [RamadanAdminController::class, 'index'])->name('index');
        Route::put('/dashboard-visibility', [RamadanDashboardSettingController::class, 'update'])->name('dashboard-visibility.update');
        Route::post('/periods', [RamadanPeriodController::class, 'store'])->name('periods.store');
        Route::post('/periods/sync', [RamadanPeriodController::class, 'sync'])->name('periods.sync');
        Route::put('/periods/{period}', [RamadanPeriodController::class, 'update'])->name('periods.update');
        Route::patch('/periods/{period}/use-suggested', [RamadanPeriodController::class, 'useSuggested'])->name('periods.use-suggested');
        Route::patch('/periods/{period}/confirm', [RamadanPeriodController::class, 'confirm'])->name('periods.confirm');
        Route::patch('/periods/{period}/activate', [RamadanPeriodController::class, 'activate'])->name('periods.activate');
        Route::patch('/periods/{period}/deactivate', [RamadanPeriodController::class, 'deactivate'])->name('periods.deactivate');
        Route::post('/guidance', [RamadanGuidanceAdminController::class, 'store'])->name('guidance.store');
        Route::put('/guidance/{guidance}', [RamadanGuidanceAdminController::class, 'update'])->name('guidance.update');
        Route::patch('/guidance/{guidance}/publish', [RamadanGuidanceAdminController::class, 'publish'])->name('guidance.publish');
        Route::patch('/guidance/{guidance}/deactivate', [RamadanGuidanceAdminController::class, 'deactivate'])->name('guidance.deactivate');
        Route::get('/reference-data/mobilization-methods', [MobilizationMethodController::class, 'index'])->name('mobilization-methods.index');
        Route::post('/mobilization-methods', [MobilizationMethodController::class, 'store'])->name('mobilization-methods.store');
        Route::put('/mobilization-methods/{method}', [MobilizationMethodController::class, 'update'])->name('mobilization-methods.update');
        Route::patch('/mobilization-methods/{method}/toggle', [MobilizationMethodController::class, 'toggle'])->name('mobilization-methods.toggle');
    });
    Route::get('/dashboard/admin/relations-reference-data', [RelationsReferenceDataController::class, 'index'])->middleware('role:super_admin')->name('role.super_admin.relations_reference_data.index');
    Route::post('/dashboard/admin/relations-reference-data/{resource}', [RelationsReferenceDataController::class, 'store'])->middleware('role:super_admin')->name('role.super_admin.relations_reference_data.store');
    Route::put('/dashboard/admin/relations-reference-data/{resource}/{id}', [RelationsReferenceDataController::class, 'update'])->whereNumber('id')->middleware('role:super_admin')->name('role.super_admin.relations_reference_data.update');
    Route::patch('/dashboard/admin/relations-reference-data/{resource}/{id}/toggle', [RelationsReferenceDataController::class, 'toggle'])->whereNumber('id')->middleware('role:super_admin')->name('role.super_admin.relations_reference_data.toggle');
    Route::delete('/dashboard/admin/relations-reference-data/{resource}/{id}', [RelationsReferenceDataController::class, 'destroy'])->whereNumber('id')->middleware('role:super_admin')->name('role.super_admin.relations_reference_data.destroy');
    Route::get('/dashboard/admin/ramadan-reference-data', [RamadanReferenceDataController::class, 'index'])->middleware('role:super_admin')->name('role.super_admin.ramadan_reference_data.index');
    Route::post('/dashboard/admin/ramadan-reference-data/{resource}', [RamadanReferenceDataController::class, 'store'])->middleware('role:super_admin')->name('role.super_admin.ramadan_reference_data.store');
    Route::put('/dashboard/admin/ramadan-reference-data/{resource}/{id}', [RamadanReferenceDataController::class, 'update'])->whereNumber('id')->middleware('role:super_admin')->name('role.super_admin.ramadan_reference_data.update');
    Route::post('/dashboard/admin/site-settings/cache/refresh', [SuperAdminSiteSettingsController::class, 'refreshReportCache'])->middleware('role:super_admin')->name('role.super_admin.site_settings.cache.refresh');
    Route::delete('/dashboard/admin/site-settings/cache/report', [SuperAdminSiteSettingsController::class, 'deleteReportCache'])->middleware('role:super_admin')->name('role.super_admin.site_settings.cache.delete');
    Route::delete('/dashboard/admin/site-settings/cache/application', [SuperAdminSiteSettingsController::class, 'clearApplicationCache'])->middleware('role:super_admin')->name('role.super_admin.site_settings.cache.clear_all');
    Route::get('/dashboard/admin/monthly-activities/change-requests/reports', [MonthlyActivityReportsController::class, 'changeRequestReports'])->middleware('role:super_admin|admin')->name('role.super_admin.monthly_activities.change_requests.reports');
    Route::get('/dashboard/admin/evaluation-assignments', [SuperAdminEvaluationAssignmentsController::class, 'index'])->middleware('role:super_admin')->name('role.super_admin.evaluation_assignments.index');
    Route::put('/dashboard/admin/evaluation-assignments/{user}', [SuperAdminEvaluationAssignmentsController::class, 'update'])->middleware('role:super_admin')->name('role.super_admin.evaluation_assignments.update');
    Route::get('/dashboard/admin/roles', [SuperAdminRolesManagementController::class, 'index'])->middleware('role_or_permission:super_admin|roles.view')->name('role.super_admin.roles');
    Route::post('/dashboard/admin/roles', [SuperAdminRolesManagementController::class, 'store'])->middleware('role_or_permission:super_admin|roles.manage')->name('role.super_admin.roles.store');
    Route::put('/dashboard/admin/roles/{role}', [SuperAdminRolesManagementController::class, 'update'])->middleware('role_or_permission:super_admin|roles.manage')->name('role.super_admin.roles.update');
    Route::delete('/dashboard/admin/roles/{role}', [SuperAdminRolesManagementController::class, 'destroy'])->middleware('role_or_permission:super_admin|roles.manage')->name('role.super_admin.roles.destroy');
    Route::get('/dashboard/admin/workflows', [SuperAdminWorkflowsController::class, 'index'])->middleware('role_or_permission:super_admin|workflows.manage')->name('role.super_admin.workflows');
    Route::post('/dashboard/admin/workflows', [SuperAdminWorkflowsController::class, 'store'])->middleware('role_or_permission:super_admin|workflows.manage')->name('role.super_admin.workflows.store');
    Route::put('/dashboard/admin/workflows/{workflow}', [SuperAdminWorkflowsController::class, 'update'])->middleware('role_or_permission:super_admin|workflows.manage')->name('role.super_admin.workflows.update');
    Route::delete('/dashboard/admin/workflows/{workflow}', [SuperAdminWorkflowsController::class, 'destroy'])->middleware('role_or_permission:super_admin|workflows.manage')->name('role.super_admin.workflows.destroy');
    Route::post('/dashboard/admin/workflows/{workflow}/steps', [SuperAdminWorkflowsController::class, 'storeStep'])->middleware('role_or_permission:super_admin|workflows.manage')->name('role.super_admin.workflow_steps.store');
    Route::put('/dashboard/admin/workflow-steps/{step}', [SuperAdminWorkflowsController::class, 'updateStep'])->middleware('role_or_permission:super_admin|workflows.manage')->name('role.super_admin.workflow_steps.update');
    Route::delete('/dashboard/admin/workflow-steps/{step}', [SuperAdminWorkflowsController::class, 'destroyStep'])->middleware('role_or_permission:super_admin|workflows.manage')->name('role.super_admin.workflow_steps.destroy');
    Route::get('/dashboard/admin/users', [SuperAdminUsersManagementController::class, 'index'])->middleware('role_or_permission:super_admin|users.view')->name('role.super_admin.users');
    Route::post('/dashboard/admin/users', [SuperAdminUsersManagementController::class, 'store'])->middleware('role_or_permission:super_admin|users.manage')->name('role.super_admin.users.store');
    Route::get('/dashboard/admin/users/{user}', [SuperAdminUsersManagementController::class, 'show'])->middleware('role_or_permission:super_admin|users.view')->name('role.super_admin.users.show');
    Route::put('/dashboard/admin/users/{user}', [SuperAdminUsersManagementController::class, 'update'])->middleware('role_or_permission:super_admin|users.manage')->name('role.super_admin.users.update');
    Route::delete('/dashboard/admin/users/{user}', [SuperAdminUsersManagementController::class, 'destroy'])->middleware('role_or_permission:super_admin|users.manage')->name('role.super_admin.users.destroy');
    Route::get('/dashboard/admin/branches', [SuperAdminBranchesManagementController::class, 'index'])->middleware('role:super_admin')->name('role.super_admin.branches');
    Route::post('/dashboard/admin/branches', [SuperAdminBranchesManagementController::class, 'store'])->middleware('role:super_admin')->name('role.super_admin.branches.store');
    Route::put('/dashboard/admin/branches/{branch}', [SuperAdminBranchesManagementController::class, 'update'])->middleware('role:super_admin')->name('role.super_admin.branches.update');
    Route::delete('/dashboard/admin/branches/{branch}', [SuperAdminBranchesManagementController::class, 'destroy'])->middleware('role:super_admin')->name('role.super_admin.branches.destroy');
    Route::get('/dashboard/admin/approvals', [SuperAdminApprovalsController::class, 'index'])->middleware('role:super_admin')->name('role.super_admin.approvals');

    Route::get('/dashboard/admin/events-lookups', [EventLookupsController::class, 'index'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.index');
    Route::post('/dashboard/admin/events-lookups/departments', [EventLookupsController::class, 'storeDepartment'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.departments.store');
    Route::put('/dashboard/admin/events-lookups/departments/{department}', [EventLookupsController::class, 'updateDepartment'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.departments.update');
    Route::post('/dashboard/admin/events-lookups/evaluation-questions', [EventLookupsController::class, 'storeEvaluationQuestion'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.evaluation_questions.store');
    Route::put('/dashboard/admin/events-lookups/evaluation-questions/{evaluationQuestion}', [EventLookupsController::class, 'updateEvaluationQuestion'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.evaluation_questions.update');
    Route::post('/dashboard/admin/events-lookups/department-units', [EventLookupsController::class, 'storeDepartmentUnit'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.department_units.store');
    Route::put('/dashboard/admin/events-lookups/department-units/{departmentUnit}', [EventLookupsController::class, 'updateDepartmentUnit'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.department_units.update');
    Route::post('/dashboard/admin/events-lookups/event-categories', [EventLookupsController::class, 'storeEventCategory'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.event_categories.store');
    Route::put('/dashboard/admin/events-lookups/event-categories/{eventCategory}', [EventLookupsController::class, 'updateEventCategory'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.event_categories.update');
    Route::post('/dashboard/admin/events-lookups/status-lookups', [EventLookupsController::class, 'storeStatusLookup'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.status_lookups.store');
    Route::put('/dashboard/admin/events-lookups/status-lookups/{eventStatusLookup}', [EventLookupsController::class, 'updateStatusLookup'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.status_lookups.update');
    Route::post('/dashboard/admin/events-lookups/zaha-time-options', [EventLookupsController::class, 'storeZahaTimeOption'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.zaha_time_options.store');
    Route::put('/dashboard/admin/events-lookups/zaha-time-options/{zahaTimeOption}', [EventLookupsController::class, 'updateZahaTimeOption'])->middleware('role:super_admin')->name('role.super_admin.events_lookups.zaha_time_options.update');
    Route::redirect('/dashboard/relations/manager', '/dashboard')->name('role.relations_manager.dashboard'); // Phase 2: retired orphan launcher dashboard
    Route::redirect('/dashboard/relations/officer', '/dashboard')->name('role.relations_officer.dashboard'); // Phase 2: retired orphan launcher dashboard
    Route::get('/dashboard/relations/agenda', [RelationsAgendaEventsController::class, 'index'])->middleware('role_or_permission:relations_manager|relations_officer|executive_manager|programs_manager|super_admin|agenda.view')->middleware('branch.isolation')->name('role.relations.agenda.index');
    Route::get('/dashboard/relations/agenda/create', [RelationsAgendaEventsController::class, 'create'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|agenda.create')->name('role.relations.agenda.create');
    Route::post('/dashboard/relations/agenda', [RelationsAgendaEventsController::class, 'store'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|agenda.create')->name('role.relations.agenda.store');
    Route::get('/dashboard/relations/agenda/{agendaEvent}/edit', [RelationsAgendaEventsController::class, 'edit'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|agenda.update')->whereNumber('agendaEvent')->name('role.relations.agenda.edit');
    Route::put('/dashboard/relations/agenda/{agendaEvent}', [RelationsAgendaEventsController::class, 'update'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|agenda.update')->whereNumber('agendaEvent')->name('role.relations.agenda.update');
    Route::delete('/dashboard/relations/agenda/{agendaEvent}', [RelationsAgendaEventsController::class, 'destroy'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|agenda.delete')->whereNumber('agendaEvent')->name('role.relations.agenda.destroy');
    Route::patch('/dashboard/relations/agenda/{agendaEvent}/submit', [RelationsAgendaEventsController::class, 'submit'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|agenda.update')->whereNumber('agendaEvent')->name('role.relations.agenda.submit');
    Route::patch('/dashboard/relations/agenda/{agendaEvent}/unit-participation', [RelationsAgendaEventsController::class, 'updateUnitParticipation'])->middleware('role_or_permission:relations_manager|workshops_secretary|communication_head|super_admin|agenda.participation.update')->whereNumber('agendaEvent')->name('role.relations.agenda.unit_participation.update');
    Route::patch('/dashboard/relations/agenda/{agendaEvent}/branch-participation', [RelationsAgendaEventsController::class, 'updateBranchParticipation'])->middleware('role_or_permission:relations_officer|super_admin|agenda.participation.update')->whereNumber('agendaEvent')->name('role.relations.agenda.branch_participation.update');
    Route::post('/dashboard/relations/agenda/{agendaEvent}/quick-subscribe', [RelationsAgendaEventsController::class, 'quickSubscribeBranchToPlan'])->middleware('role_or_permission:relations_officer|super_admin|agenda.participation.update')->whereNumber('agendaEvent')->name('role.relations.agenda.quick_subscribe');
    Route::get('/dashboard/relations/agenda/approvals', [RelationsAgendaApprovalsController::class, 'index'])->name('role.relations.approvals.index');
    Route::put('/dashboard/relations/agenda/approvals/{agendaEvent}', [RelationsAgendaApprovalsController::class, 'update'])->name('role.relations.approvals.update');
    Route::put('/dashboard/relations/agenda/approvals/delete-requests/{deleteRequest}', [RelationsAgendaApprovalsController::class, 'decideDeleteRequest'])->name('role.relations.approvals.delete_requests.update');
    Route::put('/dashboard/relations/agenda/approvals/edit-requests/{editRequest}', [RelationsAgendaApprovalsController::class, 'decideEditRequest'])->name('role.relations.approvals.edit_requests.update');
    Route::get('/dashboard/relations/agenda/{agendaEvent}', [RelationsAgendaEventsController::class, 'show'])->middleware('role_or_permission:relations_manager|relations_officer|executive_manager|programs_manager|super_admin|agenda.view')->middleware('branch.isolation')->whereNumber('agendaEvent')->name('role.relations.agenda.show');
    Route::redirect('/dashboard/programs/manager', '/dashboard')->name('role.programs_manager.dashboard'); // Phase 2: retired orphan launcher dashboard
    Route::redirect('/dashboard/programs/officer', '/dashboard')->name('role.programs_officer.dashboard'); // Phase 2: retired orphan launcher dashboard
    Route::prefix('dashboard/events/bazaars')->name('events.bazaars.')->middleware(['branch.isolation'])->group(function () {
        Route::get('/', [BazaarController::class, 'index'])->middleware('permission:bazaars.view')->name('index');
        Route::get('/calendar', [BazaarController::class, 'calendar'])->middleware('permission:bazaars.view')->name('calendar');
        Route::get('/create', [BazaarController::class, 'create'])->middleware('permission:bazaars.create')->name('create');
        Route::post('/', [BazaarController::class, 'store'])->middleware('permission:bazaars.create')->name('store');
        Route::get('/{bazaar}', [BazaarController::class, 'show'])->middleware('permission:bazaars.view')->whereNumber('bazaar')->name('show');
        Route::get('/{bazaar}/edit', [BazaarController::class, 'edit'])->middleware('permission:bazaars.edit')->whereNumber('bazaar')->name('edit');
        Route::put('/{bazaar}', [BazaarController::class, 'update'])->middleware('permission:bazaars.edit')->whereNumber('bazaar')->name('update');
        Route::post('/{bazaar}/submit', [BazaarController::class, 'submit'])->middleware('permission:bazaars.submit')->whereNumber('bazaar')->name('submit');
        Route::post('/{bazaar}/decision', [BazaarController::class, 'decide'])->middleware('permission:bazaars.approve')->whereNumber('bazaar')->name('decision');
        Route::get('/{bazaar}/execution', [BazaarController::class, 'execution'])->middleware('permission:bazaars.execute')->whereNumber('bazaar')->name('execution');
        Route::put('/{bazaar}/execution', [BazaarController::class, 'saveExecution'])->middleware('permission:bazaars.post_execution')->whereNumber('bazaar')->name('execution.update');
        Route::post('/discounts/{discount}/decision', [BazaarController::class, 'decideDiscount'])->middleware('permission:bazaars.discount_review')->whereNumber('discount')->name('discounts.decision');
        Route::post('/{bazaar}/verify', [BazaarController::class, 'verify'])->middleware('permission:bazaars.monitor')->whereNumber('bazaar')->name('verify');
        Route::post('/{bazaar}/close', [BazaarController::class, 'close'])->middleware('permission:bazaars.close')->whereNumber('bazaar')->name('close');
    });

    Route::prefix('dashboard/events/ramadan/iftars')->name('events.ramadan.iftars.')->middleware('branch.isolation')->group(function () {
        Route::get('/references/organizations', [RamadanReferenceController::class, 'organizations'])->name('references.organizations.index');
        Route::post('/references/organizations', [RamadanReferenceController::class, 'storeOrganization'])->name('references.organizations.store');
        Route::get('/references/local-communities', [RamadanReferenceController::class, 'localCommunities'])->name('references.local-communities.index');
        Route::post('/references/local-communities', [RamadanReferenceController::class, 'storeLocalCommunity'])->name('references.local-communities.store');
        Route::get('/', [RamadanIftarWorkspaceController::class, 'index'])->middleware('role_or_permission:relations_manager|relations_officer|supervisor|branch_coordinator|executive_manager|followup_officer|super_admin|ramadan_iftars.view')->name('index');
        Route::get('/calendar', [RamadanIftarWorkspaceController::class, 'calendar'])->middleware('role_or_permission:relations_manager|relations_officer|supervisor|branch_coordinator|executive_manager|followup_officer|super_admin|ramadan_iftars.view')->name('calendar');
        Route::get('/create', [RamadanIftarController::class, 'create'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|ramadan_iftars.create')->name('create');
        Route::post('/', [RamadanIftarController::class, 'store'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|ramadan_iftars.create')->name('store');
        Route::get('/{ramadanIftar}/edit', [RamadanIftarController::class, 'edit'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|ramadan_iftars.edit')->whereNumber('ramadanIftar')->name('edit');
        Route::put('/{ramadanIftar}', [RamadanIftarController::class, 'update'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|ramadan_iftars.edit')->whereNumber('ramadanIftar')->name('update');
        Route::post('/{ramadanIftar}/submit', [RamadanIftarSubmissionController::class, 'submit'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|ramadan_iftars.submit')->whereNumber('ramadanIftar')->name('submit');
        Route::get('/{ramadanIftar}/execution', [RamadanIftarExecutionController::class, 'show'])->middleware('role_or_permission:relations_officer|super_admin|ramadan_iftars.execute')->whereNumber('ramadanIftar')->name('execution.show');
        Route::post('/{ramadanIftar}/start-execution', [RamadanIftarExecutionController::class, 'start'])->middleware('role_or_permission:relations_officer|super_admin|ramadan_iftars.execute')->whereNumber('ramadanIftar')->name('execution.start');
        Route::put('/{ramadanIftar}/execution', [RamadanIftarExecutionController::class, 'update'])->middleware('role_or_permission:relations_officer|super_admin|ramadan_iftars.execute')->whereNumber('ramadanIftar')->name('execution.update');
        Route::post('/{ramadanIftar}/complete-execution', [RamadanIftarExecutionController::class, 'complete'])->middleware('role_or_permission:relations_officer|super_admin|ramadan_iftars.execute')->whereNumber('ramadanIftar')->name('execution.complete');
        Route::post('/{ramadanIftar}/close', [RamadanIftarClosureController::class, 'store'])->middleware('role_or_permission:supervisor|super_admin|ramadan_iftars.close')->whereNumber('ramadanIftar')->name('close');
        Route::get('/{ramadanIftar}/change-request', [RamadanIftarChangeRequestController::class, 'create'])->middleware('permission:ramadan_iftars.change_request.create')->whereNumber('ramadanIftar')->name('change-request.create');
        Route::post('/{ramadanIftar}/change-request', [RamadanIftarChangeRequestController::class, 'store'])->middleware('permission:ramadan_iftars.change_request.create')->whereNumber('ramadanIftar')->name('change-request.store');
        Route::get('/{ramadanIftar}/monitoring', [RamadanIftarMonitoringController::class, 'index'])->middleware('role_or_permission:followup_officer|super_admin|ramadan_iftars.monitor')->whereNumber('ramadanIftar')->name('monitoring.index');
        Route::post('/{ramadanIftar}/monitoring', [RamadanIftarMonitoringController::class, 'store'])->middleware('role_or_permission:followup_officer|super_admin|ramadan_iftars.monitor')->whereNumber('ramadanIftar')->name('monitoring.store');
        Route::put('/{ramadanIftar}/monitoring/{monitoringReport}', [RamadanIftarMonitoringController::class, 'update'])->middleware('role_or_permission:followup_officer|super_admin|ramadan_iftars.monitor')->whereNumber('ramadanIftar')->whereNumber('monitoringReport')->name('monitoring.update');
        Route::get('/{ramadanIftar}', [RamadanIftarWorkspaceController::class, 'show'])->middleware('role_or_permission:relations_manager|relations_officer|supervisor|branch_coordinator|executive_manager|followup_officer|super_admin|ramadan_iftars.view')->whereNumber('ramadanIftar')->name('show');
    });
    Route::prefix('dashboard/events/ramadan/change-requests')->name('events.ramadan.change-requests.reviews.')->middleware(['branch.isolation', 'permission:ramadan_iftars.change_request.review'])->group(function () {
        Route::get('/', [RamadanIftarChangeRequestReviewController::class, 'index'])->name('index');
        Route::get('/{changeRequest}', [RamadanIftarChangeRequestReviewController::class, 'show'])->whereNumber('changeRequest')->name('show');
        Route::post('/{changeRequest}/decision', [RamadanIftarChangeRequestReviewController::class, 'decide'])->whereNumber('changeRequest')->name('decision');
    });
    Route::prefix('dashboard/events/ramadan/approvals')->name('events.ramadan.approvals.')->middleware(['branch.isolation', 'role_or_permission:supervisor|branch_coordinator|relations_manager|executive_manager|super_admin|ramadan_iftars.approve'])->group(function () {
        Route::get('/', [RamadanIftarApprovalQueueController::class, 'index'])->name('index');
        Route::get('/{ramadanIftar}', [RamadanIftarApprovalQueueController::class, 'show'])->whereNumber('ramadanIftar')->name('show');
        Route::post('/{ramadanIftar}/decision', [RamadanIftarApprovalDecisionController::class, 'decide'])->whereNumber('ramadanIftar')->name('decision');
    });
    Route::prefix('dashboard/events/ramadan/monitoring-reviews')->name('events.ramadan.monitoring-reviews.')->middleware(['branch.isolation', 'role_or_permission:supervisor|super_admin|ramadan_iftars.monitor.review'])->group(function () {
        Route::get('/', [RamadanMonitoringReviewController::class, 'index'])->name('index');
        Route::get('/{monitoringReport}', [RamadanMonitoringReviewController::class, 'show'])->whereNumber('monitoringReport')->name('show');
        Route::post('/{monitoringReport}/decision', [RamadanMonitoringReviewController::class, 'decide'])->whereNumber('monitoringReport')->name('decision');
    });
    Route::prefix('dashboard/events/ramadan/guidance')->name('events.ramadan.guidance.')->middleware(['branch.isolation', 'role_or_permission:relations_manager|relations_officer|super_admin|ramadan_iftars.create'])->group(function () {
        Route::get('/', [RamadanGuidanceController::class, 'show'])->name('show');
        Route::post('/accept', [RamadanGuidanceController::class, 'accept'])->name('accept');
        Route::get('/edit', [RamadanGuidanceController::class, 'edit'])->middleware('role:super_admin')->name('edit');
        Route::post('/revision', [RamadanGuidanceController::class, 'update'])->middleware('role:super_admin')->name('update');
    });

    Route::get('/dashboard/relations/monthly-activities', [MonthlyActivitiesBrowseController::class, 'index'])->middleware('role_or_permission:relations_manager|relations_officer|volunteer_coordinator|programs_manager|super_admin|monthly_activities.view')->middleware('branch.isolation')->name('role.relations.activities.index');
    Route::get('/dashboard/relations/monthly-activities/calendar', [MonthlyActivityCalendarController::class, 'calendar'])->middleware('role_or_permission:relations_manager|relations_officer|volunteer_coordinator|programs_manager|super_admin|monthly_activities.view')->middleware('branch.isolation')->name('role.relations.activities.calendar');
    Route::get('/dashboard/relations/monthly-activities/trash', [MonthlyActivityTrashController::class, 'trash'])->middleware('role_or_permission:relations_manager|relations_officer|supervisor|branch_coordinator|volunteer_coordinator|super_admin|monthly_activities.view')->middleware('branch.isolation')->name('role.relations.activities.trash');
    Route::get('/dashboard/relations/monthly-activities/returned-feedback', [MonthlyActivityFeedbackController::class, 'returnedFeedback'])->middleware('role:relations_manager|relations_officer|super_admin')->middleware('branch.isolation')->name('role.relations.activities.returned_feedback');
    Route::get('/dashboard/relations/monthly-activities/post-execution-feedback', [MonthlyActivityFeedbackController::class, 'postExecutionFeedback'])->middleware('role:volunteer_coordinator|super_admin')->middleware('branch.isolation')->name('role.relations.activities.post_execution_feedback');
    Route::patch('/dashboard/relations/monthly-activities/trash/{monthlyActivity}/restore', [MonthlyActivityTrashController::class, 'restore'])->middleware('role:super_admin|admin')->middleware('branch.isolation')->name('role.relations.activities.trash.restore');
    Route::post('/dashboard/relations/monthly-activities/sync-from-agenda', [MonthlyActivityPlanningController::class, 'syncFromAgenda'])->middleware('role:relations_manager|relations_officer|super_admin')->middleware('branch.isolation')->name('role.relations.activities.sync_from_agenda');
    Route::get('/dashboard/relations/monthly-activities/create', [MonthlyActivityPlanningController::class, 'create'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|monthly_activities.create')->middleware('branch.isolation')->name('role.relations.activities.create');
    Route::post('/dashboard/relations/monthly-activities', [MonthlyActivityPlanningController::class, 'store'])->middleware('role_or_permission:relations_manager|relations_officer|super_admin|monthly_activities.create')->middleware('branch.isolation')->name('role.relations.activities.store');
    Route::get('/dashboard/relations/monthly-activities/deleted/{monthlyActivity}', [MonthlyActivityWorkspaceController::class, 'showDeleted'])->middleware('role:relations_manager|relations_officer|supervisor|branch_coordinator|followup_officer|evaluation_officer|evaluation_followup_viewer|volunteer_coordinator|communication_head|transport_officer|movement_manager|administrative_unit_manager|super_admin')->name('role.relations.activities.deleted.show');
    Route::get('/dashboard/relations/monthly-activities/{monthlyActivity}/edit', [MonthlyActivityPlanningController::class, 'edit'])->middleware('role:relations_manager|relations_officer|supervisor|branch_coordinator|followup_officer|evaluation_officer|evaluation_followup_viewer|volunteer_coordinator|communication_head|transport_officer|movement_manager|administrative_unit_manager|super_admin')->name('role.relations.activities.edit');
    Route::get('/dashboard/relations/monthly-activities/{monthlyActivity}', [MonthlyActivityWorkspaceController::class, 'show'])->middleware('role:relations_manager|relations_officer|supervisor|branch_coordinator|followup_officer|evaluation_officer|evaluation_followup_viewer|volunteer_coordinator|communication_head|transport_officer|movement_manager|administrative_unit_manager|programs_manager|super_admin')->name('role.relations.activities.show');
    Route::put('/dashboard/relations/monthly-activities/{monthlyActivity}', [MonthlyActivityPlanningController::class, 'update'])->middleware('role:relations_manager|relations_officer|supervisor|branch_coordinator|followup_officer|evaluation_officer|volunteer_coordinator|communication_head|transport_officer|movement_manager|administrative_unit_manager|super_admin')->name('role.relations.activities.update');
    Route::delete('/dashboard/relations/monthly-activities/{monthlyActivity}', [MonthlyActivityTrashController::class, 'destroy'])->middleware('role:relations_manager|relations_officer|supervisor|branch_coordinator|super_admin')->name('role.relations.activities.destroy');
    Route::patch('/dashboard/relations/monthly-activities/{monthlyActivity}/submit', [MonthlyActivityLifecycleController::class, 'submit'])->middleware('role:relations_manager|relations_officer|supervisor|relations_officer|super_admin')->name('role.relations.activities.submit');
    Route::patch('/dashboard/relations/monthly-activities/{monthlyActivity}/close', [MonthlyActivityLifecycleController::class, 'close'])->middleware('role:relations_manager|relations_officer|supervisor|relations_officer|super_admin')->name('role.relations.activities.close');
    Route::post('/dashboard/programs/monthly-activities/{monthlyActivity}/supplies', [ProgramsMonthlyActivitySuppliesController::class, 'store'])->middleware('role:programs_officer')->name('role.programs.supplies.store');
    Route::put('/dashboard/programs/supplies/{monthlyActivitySupply}', [ProgramsMonthlyActivitySuppliesController::class, 'update'])->middleware('role:programs_officer')->name('role.programs.supplies.update');
    Route::delete('/dashboard/programs/supplies/{monthlyActivitySupply}', [ProgramsMonthlyActivitySuppliesController::class, 'destroy'])->middleware('role:programs_officer')->name('role.programs.supplies.destroy');
    Route::post('/dashboard/programs/monthly-activities/{monthlyActivity}/team', [ProgramsMonthlyActivityTeamController::class, 'store'])->middleware('role:programs_officer')->name('role.programs.team.store');
    Route::put('/dashboard/programs/team/{monthlyActivityTeam}', [ProgramsMonthlyActivityTeamController::class, 'update'])->middleware('role:programs_officer')->name('role.programs.team.update');
    Route::delete('/dashboard/programs/team/{monthlyActivityTeam}', [ProgramsMonthlyActivityTeamController::class, 'destroy'])->middleware('role:programs_officer')->name('role.programs.team.destroy');
    Route::post('/dashboard/programs/monthly-activities/{monthlyActivity}/attachments', [ProgramsMonthlyActivityAttachmentsController::class, 'store'])->middleware('role:programs_officer|relations_manager|relations_officer|super_admin')->name('role.programs.attachments.store');
    Route::get('/dashboard/programs/attachments/{monthlyActivityAttachment}/download', [ProgramsMonthlyActivityAttachmentsController::class, 'download'])->middleware('role:programs_manager|programs_officer|relations_manager|relations_officer|supervisor|branch_coordinator|followup_officer|evaluation_officer|evaluation_followup_viewer|volunteer_coordinator|communication_head|transport_officer|movement_manager|administrative_unit_manager|super_admin')->name('role.programs.attachments.download');
    Route::delete('/dashboard/programs/attachments/{monthlyActivityAttachment}', [ProgramsMonthlyActivityAttachmentsController::class, 'destroy'])->middleware('role:programs_officer|relations_manager|relations_officer|super_admin')->name('role.programs.attachments.destroy');
    Route::get('/dashboard/programs/monthly-activities/approvals', [MonthlyActivityApprovalQueueController::class, 'index'])->name('role.programs.approvals.index');
    Route::patch('/dashboard/programs/monthly-activities/approvals/{monthlyActivity}/post-execution-decision', [MonthlyActivityPostExecutionDecisionController::class, 'decidePostExecution'])->name('role.programs.approvals.post_execution_decision');
    Route::get('/dashboard/programs/monthly-activities/approvals/{monthlyActivity}/details', [MonthlyActivityApprovalQueueController::class, 'details'])->name('role.programs.approvals.details');

    Route::get('/dashboard/programs/workshops-requests', [WorkshopsRequestsController::class, 'index'])->middleware('role:workshops_secretary|super_admin')->name('role.programs.workshops_requests.index');
    Route::put('/dashboard/programs/workshops-requests/{workshopsRequest}', [WorkshopsRequestsController::class, 'update'])->middleware('role:workshops_secretary|super_admin')->name('role.programs.workshops_requests.update');
    Route::get('/dashboard/programs/communications-requests', [CommunicationsRequestsController::class, 'index'])->middleware('role:communication_head|super_admin')->name('role.programs.communications_requests.index');
    Route::get('/dashboard/programs/communications-requests/board', [CommunicationsRequestsController::class, 'board'])->middleware('role_or_permission:communication_head|super_admin|executive_manager|departments.view')->name('role.programs.communications_requests.board');
    Route::put('/dashboard/programs/communications-requests/{communicationsRequest}', [CommunicationsRequestsController::class, 'update'])->middleware('role:communication_head|super_admin')->name('role.programs.communications_requests.update');

    Route::put('/dashboard/programs/monthly-activities/approvals/{monthlyActivity}', [MonthlyActivityApprovalDecisionController::class, 'update'])->name('role.programs.approvals.update');
    Route::put('/dashboard/programs/monthly-activities/approvals/delete-requests/{deleteRequest}', [MonthlyActivityChangeRequestDecisionController::class, 'decideDeleteRequest'])->name('role.programs.approvals.delete_requests.update');
    Route::put('/dashboard/programs/monthly-activities/approvals/edit-requests/{editRequest}', [MonthlyActivityChangeRequestDecisionController::class, 'decideEditRequest'])->name('role.programs.approvals.edit_requests.update');
    Route::put('/dashboard/programs/monthly-activities/approvals/{monthlyActivity}/execution-need', [MonthlyActivityApprovalDecisionController::class, 'decideExecutionNeed'])->name('role.programs.approvals.execution_needs.update');
    Route::get('/dashboard/finance', [FinanceOfficerDashboardController::class, 'index'])->middleware('role:finance_officer')->name('role.finance_officer.dashboard');
    Route::get('/dashboard/finance/donations', [FinanceDonationsCashController::class, 'index'])->middleware('role:finance_officer')->name('role.finance.donations.index');
    Route::get('/dashboard/finance/donations/create', [FinanceDonationsCashController::class, 'create'])->middleware('role:finance_officer')->name('role.finance.donations.create');
    Route::post('/dashboard/finance/donations', [FinanceDonationsCashController::class, 'store'])->middleware('role:finance_officer')->name('role.finance.donations.store');
    Route::get('/dashboard/finance/donations/{donationCash}/edit', [FinanceDonationsCashController::class, 'edit'])->middleware('role:finance_officer')->name('role.finance.donations.edit');
    Route::put('/dashboard/finance/donations/{donationCash}', [FinanceDonationsCashController::class, 'update'])->middleware('role:finance_officer')->name('role.finance.donations.update');
    Route::get('/dashboard/finance/bookings', [FinanceBookingsController::class, 'index'])->middleware('role:finance_officer')->name('role.finance.bookings.index');
    Route::get('/dashboard/finance/bookings/create', [FinanceBookingsController::class, 'create'])->middleware('role:finance_officer')->name('role.finance.bookings.create');
    Route::post('/dashboard/finance/bookings', [FinanceBookingsController::class, 'store'])->middleware('role:finance_officer')->name('role.finance.bookings.store');
    Route::get('/dashboard/finance/bookings/{booking}/edit', [FinanceBookingsController::class, 'edit'])->middleware('role:finance_officer')->name('role.finance.bookings.edit');
    Route::put('/dashboard/finance/bookings/{booking}', [FinanceBookingsController::class, 'update'])->middleware('role:finance_officer')->name('role.finance.bookings.update');
    Route::get('/dashboard/finance/zaha-time', [FinanceZahaTimeBookingsController::class, 'index'])->middleware('role:finance_officer')->name('role.finance.zaha_time.index');
    Route::get('/dashboard/finance/zaha-time/create', [FinanceZahaTimeBookingsController::class, 'create'])->middleware('role:finance_officer')->name('role.finance.zaha_time.create');
    Route::post('/dashboard/finance/zaha-time', [FinanceZahaTimeBookingsController::class, 'store'])->middleware('role:finance_officer')->name('role.finance.zaha_time.store');
    Route::get('/dashboard/finance/zaha-time/{zahaTimeBooking}/edit', [FinanceZahaTimeBookingsController::class, 'edit'])->middleware('role:finance_officer')->name('role.finance.zaha_time.edit');
    Route::put('/dashboard/finance/zaha-time/{zahaTimeBooking}', [FinanceZahaTimeBookingsController::class, 'update'])->middleware('role:finance_officer')->name('role.finance.zaha_time.update');
    Route::get('/dashboard/finance/payments', [FinancePaymentsController::class, 'index'])->middleware('role:finance_officer')->name('role.finance.payments.index');
    Route::post('/dashboard/finance/payments', [FinancePaymentsController::class, 'store'])->middleware('role:finance_officer')->name('role.finance.payments.store');
    Route::put('/dashboard/finance/payments/{payment}', [FinancePaymentsController::class, 'update'])->middleware('role:finance_officer')->name('role.finance.payments.update');
    Route::get('/dashboard/maintenance/requests', [MaintenanceRequestsController::class, 'index'])->middleware('role:maintenance_officer')->name('role.maintenance.requests.index');
    Route::get('/dashboard/maintenance/requests/create', [MaintenanceRequestsController::class, 'create'])->middleware('role:maintenance_officer')->name('role.maintenance.requests.create');
    Route::post('/dashboard/maintenance/requests', [MaintenanceRequestsController::class, 'store'])->middleware('role:maintenance_officer')->name('role.maintenance.requests.store');
    Route::get('/dashboard/maintenance/requests/{maintenanceRequest}/edit', [MaintenanceRequestsController::class, 'edit'])->middleware('role:maintenance_officer')->name('role.maintenance.requests.edit');
    Route::put('/dashboard/maintenance/requests/{maintenanceRequest}', [MaintenanceRequestsController::class, 'update'])->middleware('role:maintenance_officer')->name('role.maintenance.requests.update');
    Route::patch('/dashboard/maintenance/requests/{maintenanceRequest}/close', [MaintenanceRequestsController::class, 'close'])->middleware('role:maintenance_officer')->name('role.maintenance.requests.close');
    Route::post('/dashboard/maintenance/requests/{maintenanceRequest}/work-details', [MaintenanceWorkDetailsController::class, 'store'])->middleware('role:maintenance_officer')->name('role.maintenance.work_details.store');
    Route::put('/dashboard/maintenance/work-details/{maintenanceWorkDetail}', [MaintenanceWorkDetailsController::class, 'update'])->middleware('role:maintenance_officer')->name('role.maintenance.work_details.update');
    Route::post('/dashboard/maintenance/requests/{maintenanceRequest}/attachments', [MaintenanceAttachmentsController::class, 'store'])->middleware('role:maintenance_officer')->name('role.maintenance.attachments.store');
    Route::delete('/dashboard/maintenance/attachments/{maintenanceAttachment}', [MaintenanceAttachmentsController::class, 'destroy'])->middleware('role:maintenance_officer')->name('role.maintenance.attachments.destroy');
    Route::get('/dashboard/maintenance/approvals', [MaintenanceApprovalsController::class, 'index'])->middleware('role:maintenance_officer')->name('role.maintenance.approvals.index');
    Route::put('/dashboard/maintenance/approvals/{maintenanceRequest}', [MaintenanceApprovalsController::class, 'update'])->middleware('role:maintenance_officer')->name('role.maintenance.approvals.update');
    Route::get('/dashboard/maintenance', [MaintenanceOfficerDashboardController::class, 'index'])->middleware('role:maintenance_officer')->name('role.maintenance_officer.dashboard');
    Route::get('/dashboard/transport/vehicles', [TransportVehiclesController::class, 'index'])->middleware('role:transport_officer')->name('role.transport.vehicles.index');
    Route::get('/dashboard/transport/vehicles/create', [TransportVehiclesController::class, 'create'])->middleware('role:transport_officer')->name('role.transport.vehicles.create');
    Route::post('/dashboard/transport/vehicles', [TransportVehiclesController::class, 'store'])->middleware('role:transport_officer')->name('role.transport.vehicles.store');
    Route::get('/dashboard/transport/vehicles/{vehicle}/edit', [TransportVehiclesController::class, 'edit'])->middleware('role:transport_officer')->name('role.transport.vehicles.edit');
    Route::put('/dashboard/transport/vehicles/{vehicle}', [TransportVehiclesController::class, 'update'])->middleware('role:transport_officer')->name('role.transport.vehicles.update');
    Route::get('/dashboard/transport/drivers', [TransportDriversController::class, 'index'])->middleware('role:transport_officer')->name('role.transport.drivers.index');
    Route::get('/dashboard/transport/drivers/create', [TransportDriversController::class, 'create'])->middleware('role:transport_officer')->name('role.transport.drivers.create');
    Route::post('/dashboard/transport/drivers', [TransportDriversController::class, 'store'])->middleware('role:transport_officer')->name('role.transport.drivers.store');
    Route::get('/dashboard/transport/drivers/{driver}/edit', [TransportDriversController::class, 'edit'])->middleware('role:transport_officer')->name('role.transport.drivers.edit');
    Route::put('/dashboard/transport/drivers/{driver}', [TransportDriversController::class, 'update'])->middleware('role:transport_officer')->name('role.transport.drivers.update');
    Route::get('/dashboard/transport/requests', [TransportTransportRequestsController::class, 'index'])->name('role.transport.requests.index');
    Route::post('/dashboard/transport/requests', [TransportTransportRequestsController::class, 'store'])->name('role.transport.requests.store');
    Route::patch('/dashboard/transport/requests/{transportRequest}/process', [TransportTransportRequestsController::class, 'process'])->middleware('role:transport_officer')->name('role.transport.requests.process');
    Route::patch('/dashboard/transport/requests/{transportRequest}/feedback', [TransportTransportRequestsController::class, 'feedback'])->name('role.transport.requests.feedback');
    Route::get('/dashboard/transport/trips', [TransportTripsController::class, 'index'])->middleware('role:transport_officer')->name('role.transport.trips.index');
    Route::get('/dashboard/transport/trips/create', [TransportTripsController::class, 'create'])->middleware('role:transport_officer')->name('role.transport.trips.create');
    Route::post('/dashboard/transport/trips', [TransportTripsController::class, 'store'])->middleware('role:transport_officer')->name('role.transport.trips.store');
    Route::get('/dashboard/transport/trips/{trip}/edit', [TransportTripsController::class, 'edit'])->middleware('role:transport_officer')->name('role.transport.trips.edit');
    Route::put('/dashboard/transport/trips/{trip}', [TransportTripsController::class, 'update'])->middleware('role:transport_officer')->name('role.transport.trips.update');
    Route::patch('/dashboard/transport/trips/{trip}/close', [TransportTripsController::class, 'close'])->middleware('role:transport_officer')->name('role.transport.trips.close');
    Route::post('/dashboard/transport/trips/{trip}/segments', [TransportTripSegmentsController::class, 'store'])->middleware('role:transport_officer')->name('role.transport.segments.store');
    Route::get('/dashboard/transport/movements', [TransportMovementsController::class, 'index'])->middleware('role:transport_officer|movement_manager|movement_editor|movement_viewer|super_admin')->name('role.transport.movements.index');
    Route::get('/dashboard/transport/movements/create', [TransportMovementsController::class, 'create'])->middleware('role:transport_officer|movement_manager|movement_editor|super_admin')->name('role.transport.movements.create');
    Route::post('/dashboard/transport/movements', [TransportMovementsController::class, 'store'])->middleware('role:transport_officer|movement_manager|movement_editor|super_admin')->name('role.transport.movements.store');
    Route::get('/dashboard/transport/movements/{movementDay}', [TransportMovementsController::class, 'show'])->middleware('role:transport_officer|movement_manager|movement_editor|movement_viewer|super_admin')->name('role.transport.movements.show');
    Route::get('/dashboard/transport/movements/{movementDay}/edit', [TransportMovementsController::class, 'edit'])->middleware('role:transport_officer|movement_manager|movement_editor|super_admin')->name('role.transport.movements.edit');
    Route::put('/dashboard/transport/movements/{movementDay}', [TransportMovementsController::class, 'update'])->middleware('role:transport_officer|movement_manager|movement_editor|super_admin')->name('role.transport.movements.update');
    Route::delete('/dashboard/transport/movements/{movementDay}', [TransportMovementsController::class, 'destroy'])->middleware('role:transport_officer|movement_manager|super_admin')->name('role.transport.movements.destroy');
    Route::put('/dashboard/transport/segments/{tripSegment}', [TransportTripSegmentsController::class, 'update'])->middleware('role:transport_officer')->name('role.transport.segments.update');
    Route::delete('/dashboard/transport/segments/{tripSegment}', [TransportTripSegmentsController::class, 'destroy'])->middleware('role:transport_officer')->name('role.transport.segments.destroy');
    Route::post('/dashboard/transport/trips/{trip}/rounds', [TransportTripRoundsController::class, 'store'])->middleware('role:transport_officer')->name('role.transport.rounds.store');
    Route::put('/dashboard/transport/rounds/{tripRound}', [TransportTripRoundsController::class, 'update'])->middleware('role:transport_officer')->name('role.transport.rounds.update');
    Route::delete('/dashboard/transport/rounds/{tripRound}', [TransportTripRoundsController::class, 'destroy'])->middleware('role:transport_officer')->name('role.transport.rounds.destroy');
    Route::get('/dashboard/transport', [TransportOfficerDashboardController::class, 'index'])->middleware('role:transport_officer')->name('role.transport_officer.dashboard');
    // KPI Guide (Phase 6): definitions only, no data → authenticated users.
    Route::get('/dashboard/kpi/guide', [KpiGuideController::class, 'index'])->name('kpi.guide');
    // KPI section (Phases 3–6). Branch scope is enforced by App\Services\Kpi\KpiScope.
    Route::prefix('dashboard/kpi')->name('kpi.')->middleware(['role_or_permission:super_admin|kpi.view', 'branch.isolation'])->group(function () {
        Route::get('/', [KpiDashboardController::class, 'overview'])->name('overview');
        Route::get('/branches', [KpiDashboardController::class, 'branches'])->name('branches.index');
        Route::get('/branches/{branch}', [KpiDashboardController::class, 'branch'])->whereNumber('branch')->name('branches.show');
        // User performance: cross-user views require super_admin or kpi.users.view (checked in KpiUserController).
        Route::get('/users', [KpiUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [KpiUserController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::get('/users/{user}/actions/{action}', [KpiUserController::class, 'actions'])->whereNumber('user')->where('action', '[a-z_]+')->name('users.actions');
        Route::get('/users/{user}/actions/{action}/export', [KpiUserController::class, 'actionsExport'])->whereNumber('user')->where('action', '[a-z_]+')->name('users.actions.export');
        Route::get('/events', [KpiDashboardController::class, 'events'])->name('events.index');
        Route::get('/events/{module}', [KpiDashboardController::class, 'event'])->where('module', 'agenda|monthly|ramadan|bazaar')->name('events.show');
        Route::get('/reports/{report}', [KpiDashboardController::class, 'report'])->where('report', 'on-time|attendance|ramadan-meals|bazaar-occupancy')->name('reports.show');
        Route::get('/reports/{report}/export', [KpiDashboardController::class, 'reportExport'])->where('report', 'on-time|attendance|ramadan-meals|bazaar-occupancy')->name('reports.export');
    });

    Route::get('/dashboard/reports/overview', [ReportsController::class, 'index'])->middleware('role_or_permission:reports_viewer|followup_officer|super_admin|reports.view')->name('role.reports.index');
    // Retired Events report pages (Phase 2, controllers removed in Phase 6) redirect to the operational reports hub; reports viewers may lack kpi.view.
    Route::redirect('/dashboard/reports/agenda', '/dashboard/reports/overview')->name('role.reports.agenda.index');
    Route::redirect('/dashboard/reports/monthly', '/dashboard/reports/overview')->name('role.reports.monthly.index');
    Route::get('/dashboard/reports/finance', [FinanceReportsController::class, 'index'])->middleware('role_or_permission:reports_viewer|followup_officer|super_admin|reports.view')->name('role.reports.finance.index');
    Route::get('/dashboard/reports/maintenance', [MaintenanceReportsController::class, 'index'])->middleware('role_or_permission:reports_viewer|followup_officer|super_admin|reports.view')->name('role.reports.maintenance.index');
    Route::get('/dashboard/reports/transport', [TransportReportsController::class, 'index'])->middleware('role_or_permission:reports_viewer|followup_officer|super_admin|reports.view')->name('role.reports.transport.index');
    Route::get('/dashboard/reports/kpis', [MonthlyKpisController::class, 'index'])->middleware('role_or_permission:reports_viewer|followup_officer|super_admin|kpi.view')->name('role.reports.kpis.index');

    // Retired Enterprise Analytics URLs (Phase 2/6): kept as redirects to their KPI replacements for bookmarks.
    Route::redirect('/dashboard/enterprise', '/dashboard/kpi')->name('role.enterprise.dashboard');
    Route::redirect('/dashboard/enterprise/annual-planning', '/dashboard/kpi/events/agenda')->name('role.enterprise.annual_planning');
    Route::redirect('/dashboard/reports/enterprise/branch-performance', '/dashboard/kpi/branches')->name('role.reports.enterprise.branch_performance');
    Route::redirect('/dashboard/reports/enterprise/agenda-export', '/dashboard/kpi/events/agenda')->name('role.reports.enterprise.agenda_export');
    Route::redirect('/dashboard/reports/enterprise/monthly-export', '/dashboard/kpi/events/monthly')->name('role.reports.enterprise.monthly_export');
    Route::redirect('/dashboard/reports/enterprise/approval-export', '/dashboard/kpi/events/monthly')->name('role.reports.enterprise.approval_export');
    Route::redirect('/dashboard/reports/enterprise/printable', '/dashboard/kpi')->name('role.reports.enterprise.printable');
    Route::get('/dashboard/notifications/{notification}/open', [NotificationsController::class, 'open'])->name('role.notifications.open');
    Route::patch('/dashboard/notifications/{notification}/read', [NotificationsController::class, 'markRead'])->name('role.notifications.read');
    Route::post('/dashboard/archive/year', [ArchiveController::class, 'archiveYear'])->middleware('role:reports_viewer|followup_officer|super_admin')->name('role.enterprise.archive.year');
    Route::post('/dashboard/archive/year/restore', [ArchiveController::class, 'restoreYear'])->middleware('role:reports_viewer|followup_officer|super_admin')->name('role.enterprise.archive.year.restore');

    Route::redirect('/dashboard/reports', '/dashboard/reports/overview')->name('role.reports_viewer.dashboard'); // Phase 2: retired orphan launcher dashboard
    Route::get('/dashboard/staff/agenda', [StaffAgendaController::class, 'index'])->middleware('role:staff')->name('role.staff.agenda.index');
    Route::get('/dashboard/staff/activities', [StaffMonthlyActivitiesController::class, 'index'])->middleware('role:staff')->name('role.staff.activities.index');
    Route::redirect('/dashboard/staff', '/dashboard')->name('role.staff.dashboard'); // Phase 2: retired orphan launcher dashboard
});
