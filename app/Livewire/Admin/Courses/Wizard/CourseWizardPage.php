<?php

namespace App\Livewire\Admin\Courses\Wizard;

use App\Models\Course;
use App\Support\CourseWizard\CourseWizardNavigator;
use App\Support\CourseWizard\CourseWizardStateChecker;
use App\Support\CourseWizard\CourseWizardStep;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class CourseWizardPage extends Component
{
    public ?Course $course = null;

    public CourseWizardStep $currentStep = CourseWizardStep::CREATE;

    public function mount($course = null, string $step = 'create'): mixed
    {
        $this->course = $course instanceof Course ? $course : null;
        $this->currentStep = CourseWizardStep::fromRouteSegment($step);

        if ($this->currentStep->requiresCourse() && $this->course === null) {
            abort(404);
        }

        if ($this->course !== null) {
            $stateChecker = app(CourseWizardStateChecker::class);
            $navigator = app(CourseWizardNavigator::class);

            if ($stateChecker->shouldExitWizard($this->course)) {
                return $this->redirect($navigator->fallbackRoute(), navigate: false);
            }

            if (! $stateChecker->canAccess($this->course, $this->currentStep)) {
                return $this->redirect($navigator->routeFor($stateChecker->nextAvailableStep($this->course), $this->course), navigate: false);
            }
        }

        return null;
    }

    public function render()
    {
        return view('livewire.admin.courses.wizard.course-wizard-page');
    }
}

