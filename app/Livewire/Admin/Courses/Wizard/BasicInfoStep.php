<?php

namespace App\Livewire\Admin\Courses\Wizard;

use App\Enums\CourseState;
use App\Models\Course;
use App\Models\Institution;
use App\Models\Scenario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class BasicInfoStep extends Component
{
    public string $name = '';

    public string $institution_id = '';

    public string $scenario_id = '';

    public ?string $start_date = null;

    public ?string $end_date = null;

    public int|string|null $num_quarters = 4;

    public int|string|null $num_firms = 6;

    public int|string|null $days_per_quarter = null;

    public int|string|null $max_students = null;

    public float|string|null $license_fee_per_student_usd = null;

    public float|string|null $total_invoice_usd = null;

    public ?string $payment_mode = null;

    public ?string $payment_status = null;

    public bool $ai_analysis_enabled = false;

    public function mount(): void
    {
        $activeScenarios = Scenario::query()->where('active', true)->get(['id']);

        if ($activeScenarios->count() === 1) {
            $this->scenario_id = (string) $activeScenarios->first()->id;
        }
    }

    public function save()
    {
        $data = $this->validate();

        $course = Course::query()->create([
            'name' => $data['name'],
            'institution_id' => $data['institution_id'],
            'scenario_id' => $data['scenario_id'],
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'num_quarters' => $data['num_quarters'],
            'num_firms' => $data['num_firms'],
            'days_per_quarter' => $data['days_per_quarter'] ?? null,
            'max_students' => $data['max_students'] ?? null,
            'license_fee_per_student_usd' => $data['license_fee_per_student_usd'] ?? null,
            'total_invoice_usd' => $data['total_invoice_usd'] ?? null,
            'payment_mode' => $data['payment_mode'] ?? null,
            'payment_status' => $data['payment_status'] ?? null,
            'ai_analysis_enabled' => $data['ai_analysis_enabled'],
            'created_by_admin_user_id' => Auth::id(),
            'state' => CourseState::CREATED,
        ]);

        return $this->redirectRoute('admin.courses.wizard.quarters', ['course' => $course], navigate: false);
    }

    public function render()
    {
        return view('livewire.admin.courses.wizard.basic-info-step', [
            'institutions' => Institution::query()->where('active', true)->orderBy('name')->get(),
            'scenarios' => Scenario::query()->where('active', true)->orderBy('name')->get(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'institution_id' => [
                'required',
                Rule::exists('institutions', 'id')->where('active', true),
            ],
            'scenario_id' => [
                'required',
                Rule::exists('scenarios', 'id')->where('active', true),
            ],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'num_quarters' => ['required', 'integer', 'min:1'],
            'num_firms' => ['required', 'integer', 'min:1'],
            'days_per_quarter' => ['nullable', 'integer', 'min:0'],
            'max_students' => ['nullable', 'integer', 'min:0'],
            'license_fee_per_student_usd' => ['nullable', 'numeric', 'min:0'],
            'total_invoice_usd' => ['nullable', 'numeric', 'min:0'],
            'payment_mode' => ['nullable', 'string', 'max:255'],
            'payment_status' => ['nullable', 'string', 'max:255'],
            'ai_analysis_enabled' => ['boolean'],
        ];
    }
}
