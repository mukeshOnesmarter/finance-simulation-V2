<?php

use App\Enums\PermissionName;
use App\Http\Controllers\DashboardRedirectController;
use App\Http\Controllers\InvitationRegistrationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicInvitationController;
use App\Http\Controllers\Student\CertificateDownloadController;
use App\Http\Controllers\Admin\CourseResumeController;
use App\Livewire\Admin\Dashboard as AdminDashboard;
use App\Livewire\Admin\Courses\CourseIndex;
use App\Livewire\Admin\Courses\CourseShow;
use App\Livewire\Admin\Courses\Wizard\BasicInfoStep;
use App\Livewire\Admin\Courses\Wizard\CourseWizardPage;
use App\Livewire\Admin\Courses\Wizard\DecisionEnablementStep;
use App\Livewire\Admin\Courses\Wizard\DeployStep;
use App\Livewire\Admin\Courses\Wizard\FacultySelectionStep;
use App\Livewire\Admin\Courses\Wizard\IndustryConfigurationStep;
use App\Livewire\Admin\Courses\Wizard\QuarterScheduleStep;
use App\Livewire\Admin\Institutions\InstitutionCreate;
use App\Livewire\Admin\Institutions\InstitutionEdit;
use App\Livewire\Admin\Institutions\InstitutionIndex;
use App\Livewire\Admin\Products\ProductIndex;
use App\Livewire\Admin\Products\ProductShow;
use App\Livewire\Admin\Scenarios\ScenarioIndex;
use App\Livewire\Admin\Scenarios\ScenarioShow;
use App\Livewire\Admin\Users\UserCreate;
use App\Livewire\Admin\Users\UserIndex;
use App\Livewire\Faculty\Courses\CertificateManagement;
use App\Livewire\Faculty\Courses\CertificatePreview;
use App\Livewire\Faculty\Courses\CertificationReadiness;
use App\Livewire\Faculty\Courses\CourseIndex as FacultyCourseIndex;
use App\Livewire\Faculty\Courses\CourseShow as FacultyCourseShow;
use App\Livewire\Faculty\Courses\Cfx\GroundTruthAdjustments as FacultyCfxGroundTruthAdjustments;
use App\Livewire\Faculty\Courses\Cfx\AdversarialRankings as FacultyCfxAdversarialRankings;
use App\Livewire\Faculty\Courses\Cfx\OverallScores as FacultyCfxOverallScores;
use App\Livewire\Faculty\Courses\Cfx\PostBidScores as FacultyCfxPostBidScores;
use App\Livewire\Faculty\Courses\Cfx\ReasoningGrading as FacultyCfxReasoningGrading;
use App\Livewire\Faculty\Courses\Firms\FirmManager;
use App\Livewire\Faculty\Courses\Invitations\InvitationManager;
use App\Livewire\Faculty\Courses\QuarterAnalyticsOverview;
use App\Livewire\Faculty\Courses\QuarterDecisionImpactReview;
use App\Livewire\Faculty\Courses\QuarterFirmBalanceSheet;
use App\Livewire\Faculty\Courses\QuarterFirmCashFlowStatement;
use App\Livewire\Faculty\Courses\QuarterFirmComparison;
use App\Livewire\Faculty\Courses\QuarterFirmFinancialResults;
use App\Livewire\Faculty\Courses\QuarterFirmIncomeStatement;
use App\Livewire\Faculty\Courses\QuarterFirmNotes;
use App\Livewire\Faculty\Courses\QuarterFirmRanking;
use App\Livewire\Faculty\Courses\QuarterFirmResult;
use App\Livewire\Faculty\Courses\QuarterFirmStatementPack;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Livewire\Faculty\Courses\QuarterResults;
use App\Livewire\Faculty\Dashboard as FacultyDashboard;
use App\Livewire\Faculty\Notifications\NotificationInbox;
use App\Livewire\Public\CertificateVerification;
use App\Livewire\Student\Certificates\CertificateStatus as StudentCertificateStatus;
use App\Livewire\Student\Cfx\BidSubmission as StudentCfxBidSubmission;
use App\Livewire\Student\Cfx\CrossTeamStatementViewer as StudentCfxCrossTeamStatementViewer;
use App\Livewire\Student\Cfx\FinalResults as StudentCfxFinalResults;
use App\Livewire\Student\Cfx\TargetAnalysisWorkspace as StudentCfxTargetAnalysisWorkspace;
use App\Livewire\Student\Dashboard as StudentDashboard;
use App\Livewire\Student\Decisions\DecisionWorkspace;
use App\Livewire\Student\Results\BalanceSheet as StudentBalanceSheet;
use App\Livewire\Student\Results\CashFlowStatement as StudentCashFlowStatement;
use App\Livewire\Student\Results\FinancialResults as StudentFinancialResults;
use App\Livewire\Student\Results\IncomeStatement as StudentIncomeStatement;
use App\Livewire\Student\Results\Notes as StudentNotes;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/verify-certificate', CertificateVerification::class)
    ->middleware('throttle:10,1')
    ->name('public.certificates.verify');

Route::get('/invitations/{token}', [PublicInvitationController::class, 'show'])
    ->middleware('throttle:invitation-landing')
    ->name('invitations.show');

Route::get('/invitations/{token}/register', [InvitationRegistrationController::class, 'create'])
    ->middleware('throttle:invitation-registration')
    ->name('invitations.register');

Route::post('/invitations/{token}/register', [InvitationRegistrationController::class, 'store'])
    ->middleware('throttle:invitation-registration')
    ->name('invitations.register.store');

Route::get('/dashboard', DashboardRedirectController::class)
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware([
    'auth',
    'verified',
    'permission:'.PermissionName::PLATFORM_MANAGE->value.'|'.PermissionName::COURSES_MANAGE->value.'|'.PermissionName::INSTITUTIONS_MANAGE->value.'|'.PermissionName::PRODUCTS_MANAGE->value.'|'.PermissionName::SCENARIOS_MANAGE->value,
])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', AdminDashboard::class)->name('dashboard');
        Route::get('/dashboard', AdminDashboard::class)->name('dashboard.explicit');

        Route::middleware('permission:'.PermissionName::PLATFORM_MANAGE->value)
            ->group(function () {
                Route::get('/users', UserIndex::class)->name('users.index');
                Route::get('/users/create', UserCreate::class)->name('users.create');
            });

        Route::middleware('permission:'.PermissionName::INSTITUTIONS_MANAGE->value.'|'.PermissionName::PLATFORM_MANAGE->value)
            ->group(function () {
                Route::get('/institutions', InstitutionIndex::class)->name('institutions.index');
                Route::get('/institutions/create', InstitutionCreate::class)->name('institutions.create');
                Route::get('/institutions/{institution}/edit', InstitutionEdit::class)->name('institutions.edit');
            });

        Route::middleware('permission:'.PermissionName::COURSES_MANAGE->value.'|'.PermissionName::PLATFORM_MANAGE->value)
            ->group(function () {
                Route::get('/courses', CourseIndex::class)->name('courses.index');
                Route::get('/courses/create', BasicInfoStep::class)->name('courses.create');
                Route::get('/courses/{course}/resume', CourseResumeController::class)->name('courses.resume');
                Route::get('/courses/{course}', CourseShow::class)->name('courses.show');
                Route::get('/courses/{course}/wizard/quarters', QuarterScheduleStep::class)->name('courses.wizard.quarters');
                Route::get('/courses/{course}/wizard/decisions', DecisionEnablementStep::class)->name('courses.wizard.decisions');
                Route::get('/courses/{course}/wizard/industry', IndustryConfigurationStep::class)->name('courses.wizard.industry');
                Route::get('/courses/{course}/wizard/faculty', FacultySelectionStep::class)->name('courses.wizard.faculty');
                Route::get('/courses/{course}/wizard/deploy', DeployStep::class)->name('courses.wizard.deploy');
            });

        Route::middleware('permission:'.PermissionName::PRODUCTS_MANAGE->value.'|'.PermissionName::PLATFORM_MANAGE->value)
            ->group(function () {
                Route::get('/products', ProductIndex::class)->name('products.index');
                Route::get('/products/{product}', ProductShow::class)->name('products.show');
            });

        Route::middleware('permission:'.PermissionName::SCENARIOS_MANAGE->value.'|'.PermissionName::PLATFORM_MANAGE->value)
            ->group(function () {
                Route::get('/scenarios', ScenarioIndex::class)->name('scenarios.index');
                Route::get('/scenarios/{scenario}', ScenarioShow::class)->name('scenarios.show');
            });
    });

Route::middleware(['auth', 'verified', 'permission:'.PermissionName::FACULTY_COURSES_VIEW->value])
    ->prefix('faculty')
    ->name('faculty.')
    ->group(function () {
        Route::get('/', FacultyDashboard::class);
        Route::get('/dashboard', FacultyDashboard::class)->name('dashboard');
        Route::get('/courses', FacultyCourseIndex::class)->name('courses.index');
        Route::get('/courses/{course}', FacultyCourseShow::class)->name('courses.show');
        Route::get('/courses/{course}/certification-readiness', CertificationReadiness::class)->name('courses.certification-readiness');
        Route::get('/courses/{course}/certificates', CertificateManagement::class)->name('courses.certificates');
        Route::get('/courses/{course}/certificates/{certificate}/preview', CertificatePreview::class)->name('courses.certificates.preview');
        Route::get('/courses/{course}/cfx/ground-truth', FacultyCfxGroundTruthAdjustments::class)->name('courses.cfx.ground-truth');
        Route::get('/courses/{course}/cfx/reasoning-grading', FacultyCfxReasoningGrading::class)->name('courses.cfx.reasoning-grading');
        Route::get('/courses/{course}/cfx/adversarial-rankings', FacultyCfxAdversarialRankings::class)->name('courses.cfx.adversarial-rankings');
        Route::get('/courses/{course}/cfx/post-bid-scores', FacultyCfxPostBidScores::class)->name('courses.cfx.post-bid-scores');
        Route::get('/courses/{course}/cfx/overall-scores', FacultyCfxOverallScores::class)->name('courses.cfx.overall-scores');
        Route::get('/courses/{course}/invitations', InvitationManager::class)->name('courses.invitations');
        Route::get('/courses/{course}/firms', FirmManager::class)->name('courses.firms');
        Route::get('/courses/{course}/quarters', QuarterManagement::class)->name('courses.quarters');
        Route::get('/courses/{course}/quarters/{quarter}/results', QuarterResults::class)->name('courses.quarters.results');
        Route::get('/courses/{course}/quarters/{quarter}/analytics', QuarterAnalyticsOverview::class)->name('courses.quarters.analytics');
        Route::get('/courses/{course}/quarters/{quarter}/firm-rankings', QuarterFirmRanking::class)->name('courses.quarters.firm-rankings');
        Route::get('/courses/{course}/quarters/{quarter}/decision-impact', QuarterDecisionImpactReview::class)->name('courses.quarters.decision-impact');
        Route::get('/courses/{course}/quarters/{quarter}/firm-comparison', QuarterFirmComparison::class)->name('courses.quarters.firm-comparison');
        Route::get('/courses/{course}/quarters/{quarter}/firms/{firm}/result', QuarterFirmResult::class)->name('courses.quarters.firms.result');
        Route::get('/courses/{course}/quarters/{quarter}/firms/{firm}/financial-results', QuarterFirmFinancialResults::class)->name('courses.quarters.firms.financial-results');
        Route::get('/courses/{course}/quarters/{quarter}/firms/{firm}/income-statement', QuarterFirmIncomeStatement::class)->name('courses.quarters.firms.income-statement');
        Route::get('/courses/{course}/quarters/{quarter}/firms/{firm}/balance-sheet', QuarterFirmBalanceSheet::class)->name('courses.quarters.firms.balance-sheet');
        Route::get('/courses/{course}/quarters/{quarter}/firms/{firm}/cash-flow', QuarterFirmCashFlowStatement::class)->name('courses.quarters.firms.cash-flow');
        Route::get('/courses/{course}/quarters/{quarter}/firms/{firm}/notes', QuarterFirmNotes::class)->name('courses.quarters.firms.notes');
        Route::get('/courses/{course}/quarters/{quarter}/firms/{firm}/statement-pack', QuarterFirmStatementPack::class)->name('courses.quarters.firms.statement-pack');
        Route::get('/notifications', NotificationInbox::class)->name('notifications.index');
    });

Route::middleware(['auth', 'verified', 'permission:'.PermissionName::STUDENT_COURSE_VIEW->value])
    ->prefix('student')
    ->name('student.')
    ->group(function () {
        Route::get('/', StudentDashboard::class)->name('index');
        Route::get('/dashboard', StudentDashboard::class)->name('dashboard');
        Route::get('/certificate', StudentCertificateStatus::class)->name('certificate.status');
        Route::get('/certificate/download', CertificateDownloadController::class)->name('certificate.download');
        Route::get('/cfx/rival-statements', StudentCfxCrossTeamStatementViewer::class)->name('cfx.rivals');
        Route::get('/cfx/target-analysis', StudentCfxTargetAnalysisWorkspace::class)->name('cfx.target-analysis');
        Route::get('/cfx/bid-submission', StudentCfxBidSubmission::class)->name('cfx.bid-submission');
        Route::get('/cfx/final-results', StudentCfxFinalResults::class)->name('cfx.final-results');
        Route::get('/courses/{course}/quarters/{quarter}/decisions', DecisionWorkspace::class)->name('courses.quarters.decisions');
        Route::get('/results', StudentFinancialResults::class)->name('results.index');
        Route::get('/results/income-statement', StudentIncomeStatement::class)->name('results.income-statement');
        Route::get('/results/balance-sheet', StudentBalanceSheet::class)->name('results.balance-sheet');
        Route::get('/results/cash-flow', StudentCashFlowStatement::class)->name('results.cash-flow');
        Route::get('/results/notes', StudentNotes::class)->name('results.notes');
        Route::get('/holding', fn () => redirect()->route('student.dashboard'))->name('holding');
    });

require __DIR__.'/auth.php';









