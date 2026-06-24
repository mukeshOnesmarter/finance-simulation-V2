<?php

namespace App\Livewire\Admin\Institutions;

use App\Enums\PermissionName;
use App\Models\Institution;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class InstitutionCreate extends Component
{
    public string $name = '';

    public ?string $contact_email = null;

    public ?string $billing_address = null;

    public ?string $billing_contact_name = null;

    public string $timezone = 'UTC';

    public string $default_currency = 'USD';

    public bool $active = true;

    public function mount(): void
    {
        $this->authorizeInstitutionsAccess();
    }

    public function save()
    {
        $this->authorizeInstitutionsAccess();

        Institution::query()->create($this->validatedData());

        return $this->redirectRoute('admin.institutions.index', navigate: false);
    }

    public function render()
    {
        return view('livewire.admin.institutions.institution-create');
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'billing_address' => ['nullable', 'string'],
            'billing_contact_name' => ['nullable', 'string', 'max:255'],
            'timezone' => ['required', 'string', 'max:255'],
            'default_currency' => ['required', 'string', 'size:3'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(): array
    {
        $data = $this->validate();
        $data['default_currency'] = strtoupper($data['default_currency']);

        return $data;
    }

    private function authorizeInstitutionsAccess(): void
    {
        $user = Auth::user();

        abort_unless(
            $user?->can(PermissionName::INSTITUTIONS_MANAGE->value)
                || $user?->can(PermissionName::PLATFORM_MANAGE->value),
            403
        );
    }
}
