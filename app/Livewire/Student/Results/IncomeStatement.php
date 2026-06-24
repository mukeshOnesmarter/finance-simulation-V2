<?php

namespace App\Livewire\Student\Results;

use App\Enums\CourseQuarterState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\EngineResult;
use App\Support\FinancialStatements\IncomeStatementBuilder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class IncomeStatement extends Component
{
    public ?Enrollment $enrollment = null;

    public ?CourseQuarter $quarter = null;

    public ?EngineResult $engineResult = null;

    public function mount(): void
    {
        $user = Auth::user();

        abort_unless($user?->hasRole(RoleName::STUDENT->value), 403);

        $this->enrollment = $user->enrollments()
            ->whereIn('state', [EnrollmentState::ASSIGNED->value, EnrollmentState::ACTIVE->value])
            ->with([
                'course.institution',
                'course.scenario.product',
                'assignedFirm',
            ])
            ->latest('assigned_at')
            ->latest('updated_at')
            ->first();

        if ($this->enrollment === null || $this->enrollment->assignedFirm === null) {
            return;
        }

        $this->quarter = $this->enrollment->course?->quarters()
            ->where('state', CourseQuarterState::CLOSED->value)
            ->whereHas('engineResults', fn ($query) => $query->where('firm_id', $this->enrollment->assigned_to_firm_id))
            ->orderByDesc('quarter_number')
            ->first();

        if ($this->quarter === null) {
            $this->quarter = $this->enrollment->course?->quarters()
                ->where('state', CourseQuarterState::CLOSED->value)
                ->orderByDesc('quarter_number')
                ->first();
        }

        if ($this->quarter !== null) {
            $this->engineResult = EngineResult::query()
                ->where('course_quarter_id', $this->quarter->id)
                ->where('firm_id', $this->enrollment->assigned_to_firm_id)
                ->with('generatedBy')
                ->first();
        }
    }

    public function render(IncomeStatementBuilder $builder)
    {
        return view('livewire.student.results.income-statement', [
            'statement' => $this->engineResult === null ? null : $builder->build($this->engineResult),
        ]);
    }
}
