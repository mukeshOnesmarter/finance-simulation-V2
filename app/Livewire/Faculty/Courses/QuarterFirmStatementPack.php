<?php

namespace App\Livewire\Faculty\Courses;

use App\Enums\CourseQuarterState;
use App\Enums\PermissionName;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Support\FinancialStatements\BalanceSheetBuilder;
use App\Support\FinancialStatements\CashFlowStatementBuilder;
use App\Support\FinancialStatements\IncomeStatementBuilder;
use App\Support\FinancialStatements\NotesBuilder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class QuarterFirmStatementPack extends Component
{
    public Course $course;

    public CourseQuarter $quarter;

    public Firm $firm;

    public string $currentFacultyRole;

    public function mount(Course $course, CourseQuarter $quarter, Firm $firm): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);
        abort_unless($quarter->course_id === $course->id, 403);
        abort_unless($firm->course_id === $course->id, 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->currentFacultyRole = $assignment->role;
        $this->course = $course->load(['institution', 'scenario.product', 'facultyAssignments.user']);
        $this->quarter = $quarter->load(['closedByFaculty']);
        $this->firm = $firm;
    }

    public function render(
        IncomeStatementBuilder $incomeStatementBuilder,
        BalanceSheetBuilder $balanceSheetBuilder,
        CashFlowStatementBuilder $cashFlowStatementBuilder,
        NotesBuilder $notesBuilder,
    ) {
        $isClosed = $this->quarter->state === CourseQuarterState::CLOSED;
        $engineResult = $isClosed ? $this->engineResult() : null;

        return view('livewire.faculty.courses.quarter-firm-statement-pack', [
            'isClosed' => $isClosed,
            'engineResult' => $engineResult,
            'incomeStatement' => $engineResult === null ? null : $incomeStatementBuilder->build($engineResult),
            'balanceSheet' => $engineResult === null ? null : $balanceSheetBuilder->build($engineResult),
            'cashFlowStatement' => $engineResult === null ? null : $cashFlowStatementBuilder->build($engineResult),
            'notes' => $engineResult === null ? null : $notesBuilder->build($engineResult),
        ]);
    }

    private function engineResult(): ?EngineResult
    {
        return EngineResult::query()
            ->where('course_quarter_id', $this->quarter->id)
            ->where('firm_id', $this->firm->id)
            ->with('generatedBy')
            ->first();
    }
}
