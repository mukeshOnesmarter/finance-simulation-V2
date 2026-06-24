<?php

namespace App\Livewire\Admin\Courses\Wizard;

use App\Enums\CourseState;
use App\Events\CourseDeployedToFacultyBroadcast;
use App\Models\Course;
use App\Models\Firm;
use App\Models\User;
use App\Notifications\CourseDeployedToFaculty;
use App\Support\CourseWizard\CourseWizardNavigator;
use App\Support\CourseWizard\CourseWizardStateChecker;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class DeployStep extends Component
{
    public Course $course;

    public function mount(Course $course): mixed
    {
        $this->course = $course->load([
            'institution',
            'scenario',
            'quarters',
            'decisionEnablements.scenarioDecisionCategory',
            'primaryFaculty',
            'facultyAssignments.user',
            'firms',
        ]);

        if (app(CourseWizardStateChecker::class)->shouldExitWizard($this->course)) {
            return $this->redirect($this->postDeployRoute(), navigate: false);
        }

        if ($this->course->state === CourseState::CREATED) {
            return $this->redirectRoute('admin.courses.wizard.quarters', ['course' => $this->course], navigate: false);
        }

        if ($this->course->state === CourseState::QUARTERS_CONFIGURED) {
            return $this->redirectRoute('admin.courses.wizard.decisions', ['course' => $this->course], navigate: false);
        }

        if ($this->course->state === CourseState::DECISIONS_CONFIGURED) {
            return $this->redirectRoute('admin.courses.wizard.industry', ['course' => $this->course], navigate: false);
        }

        if ($this->course->state === CourseState::DEMAND_GENERATED) {
            return $this->redirectRoute('admin.courses.wizard.faculty', ['course' => $this->course], navigate: false);
        }

        return null;
    }

    public function deploy()
    {
        $this->course->refresh();

        if ($this->course->state === CourseState::DEPLOYED_TO_FACULTY) {
            return $this->redirect($this->postDeployRoute(), navigate: false);
        }

        if ($this->course->state !== CourseState::FACULTY_ASSIGNED) {
            $this->addError('deploy', 'Course must be faculty assigned before deployment.');

            return null;
        }

        DB::transaction(function (): void {
            if (Firm::query()->where('course_id', $this->course->id)->count() === 0) {
                foreach (range(1, $this->course->num_firms) as $firmNumber) {
                    $firmId = (string) Str::uuid();

                    Firm::query()->create([
                        'id' => $firmId,
                        'course_id' => $this->course->id,
                        'firm_number' => $firmNumber,
                        'name' => 'Firm '.$firmNumber,
                        'engine_seed' => Firm::calculateEngineSeed($this->course->id, $firmId),
                    ]);
                }
            }

            if ($this->course->deployed_to_faculty_at === null) {
                $this->course->forceFill(['deployed_to_faculty_at' => now()])->save();
            }

            $this->course->advanceToDeployedToFaculty(auth()->user(), 'Course deployed to faculty');
        });

        $this->course->refresh();

        $this->notifiedFacultyUsers()->each(function (User $facultyUser): void {
            $facultyUser->notify(new CourseDeployedToFaculty($this->course));
            CourseDeployedToFacultyBroadcast::dispatch($this->course, $facultyUser);
        });

        return $this->redirect($this->postDeployRoute(), navigate: false);
    }

    public function render()
    {
        return view('livewire.admin.courses.wizard.deploy-step', [
            'quarters' => $this->course->quarters()->orderBy('quarter_number')->get(),
            'decisionSummary' => $this->decisionEnablementSummary(),
            'coFaculty' => $this->coFacultyUsers(),
            'expectedFirmCount' => $this->course->num_firms,
        ]);
    }

    /**
     * @return Collection<int, User>
     */
    private function notifiedFacultyUsers(): Collection
    {
        return collect([$this->course->primaryFaculty])
            ->merge($this->coFacultyUsers())
            ->filter()
            ->unique('id')
            ->values();
    }

    /**
     * @return Collection<int, User>
     */
    private function coFacultyUsers(): Collection
    {
        return $this->course->facultyAssignments()
            ->with('user')
            ->where('role', 'co')
            ->get()
            ->pluck('user')
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, array{quarter_number: int, enabled: int, read_only: int}>
     */
    private function decisionEnablementSummary(): Collection
    {
        return $this->course->decisionEnablements()
            ->select('quarter_number')
            ->selectRaw('sum(case when enabled then 1 else 0 end) as enabled_count')
            ->selectRaw('sum(case when read_only then 1 else 0 end) as read_only_count')
            ->groupBy('quarter_number')
            ->orderBy('quarter_number')
            ->get()
            ->map(fn ($row): array => [
                'quarter_number' => (int) $row->quarter_number,
                'enabled' => (int) $row->enabled_count,
                'read_only' => (int) $row->read_only_count,
            ]);
    }

    private function postDeployRoute(): string
    {
        if (Route::has('admin.courses.show')) {
            return route('admin.courses.show', $this->course);
        }

        return route('admin.courses.index');
    }
}

