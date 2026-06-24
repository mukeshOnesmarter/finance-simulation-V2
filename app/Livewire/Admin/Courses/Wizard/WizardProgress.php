<?php

namespace App\Livewire\Admin\Courses\Wizard;

use App\Models\Course;
use App\Support\CourseWizard\CourseWizardNavigator;
use App\Support\CourseWizard\CourseWizardStep;
use Livewire\Component;

class WizardProgress extends Component
{
    public string $currentStep = 'create';

    public ?Course $course = null;

    public function render()
    {
        $step = CourseWizardStep::fromRouteSegment($this->currentStep);

        return view('livewire.admin.courses.wizard.wizard-progress', [
            'items' => app(CourseWizardNavigator::class)->progressItems($step, $this->course),
        ]);
    }
}
