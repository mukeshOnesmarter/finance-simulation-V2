<?php

namespace App\Livewire\Faculty\Courses\Cfx;

use App\Enums\PermissionName;
use App\Models\Course;
use App\Models\IntrinsicValuation;
use App\Services\Cfx\CfxGroundTruthAdjustmentService;
use App\Services\Cfx\CfxScenarioConfigService;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.faculty')]
class GroundTruthAdjustments extends Component
{
    public Course $course;

    /**
     * @var array<string, string>
     */
    public array $adjustmentAmounts = [];

    /**
     * @var array<string, string>
     */
    public array $rationales = [];

    public ?string $savedValuationId = null;

    public function mount(Course $course, CfxScenarioConfigService $scenarioConfigService): void
    {
        $user = Auth::user();

        abort_unless($user?->can(PermissionName::FACULTY_COURSES_VIEW->value), 403);

        $assignment = $course->facultyAssignments()
            ->where('user_id', $user->id)
            ->first();

        abort_if($assignment === null, 403);

        $this->course = $course->load('scenario');

        if (! $scenarioConfigService->isCfx($scenarioConfigService->fromScenario($this->course->scenario))) {
            return;
        }

        $this->loadFormState();
    }

    public function saveAdjustment(string $valuationId): void
    {
        $this->resetErrorBag();
        $valuation = $this->valuationForCourse($valuationId);

        try {
            app(CfxGroundTruthAdjustmentService::class)->applyAdjustment(
                $valuation,
                (float) ($this->adjustmentAmounts[$valuationId] ?? 0),
                $this->rationales[$valuationId] ?? null,
                Auth::user(),
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError("rationales.{$valuationId}", $exception->getMessage());

            return;
        }

        $this->savedValuationId = $valuationId;
        $this->loadFormState();
    }

    public function clearAdjustment(string $valuationId): void
    {
        $this->resetErrorBag();
        $valuation = $this->valuationForCourse($valuationId);

        app(CfxGroundTruthAdjustmentService::class)->clearAdjustment($valuation, Auth::user());
        $this->savedValuationId = $valuationId;
        $this->loadFormState();
    }

    public function render(CfxScenarioConfigService $scenarioConfigService)
    {
        $isCfx = $scenarioConfigService->isCfx($scenarioConfigService->fromScenario($this->course->scenario));

        return view('livewire.faculty.courses.cfx.ground-truth-adjustments', [
            'isCfx' => $isCfx,
            'valuations' => $isCfx ? $this->valuations() : collect(),
        ]);
    }

    public function formatMoney(mixed $value): string
    {
        return '$'.number_format((float) $value, 2);
    }

    private function loadFormState(): void
    {
        foreach ($this->valuations() as $valuation) {
            $this->adjustmentAmounts[$valuation->id] = (string) ((float) $valuation->faculty_adjustment_amount);
            $this->rationales[$valuation->id] = $valuation->faculty_adjustment_rationale ?? 'No adjustment';
        }
    }

    private function valuationForCourse(string $valuationId): IntrinsicValuation
    {
        return IntrinsicValuation::query()
            ->where('course_id', $this->course->id)
            ->whereKey($valuationId)
            ->firstOrFail();
    }

    private function valuations()
    {
        return IntrinsicValuation::query()
            ->where('course_id', $this->course->id)
            ->with(['targetFirm', 'adjustedBy'])
            ->get()
            ->sortBy(fn (IntrinsicValuation $valuation): int => (int) ($valuation->targetFirm?->firm_number ?? 0))
            ->values();
    }
}
