<?php

namespace App\Livewire\Admin\Users;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.admin')]
class UserCreate extends Component
{
    public string $name = '';

    public string $email = '';

    public string $role = 'faculty';

    public bool $active = true;

    public bool $send_invite_email = false;

    public function mount(): void
    {
        $this->authorizeUserAccess();
    }

    public function save()
    {
        $this->authorizeUserAccess();

        $data = $this->validate();

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make(Str::password(64)),
            'email_verified_at' => null,
        ]);

        $user->assignRole($data['role']);

        return $this->redirectRoute('admin.users.index', navigate: false);
    }

    public function render()
    {
        return view('livewire.admin.users.user-create', [
            'roleOptions' => [RoleName::ADMIN, RoleName::FACULTY, RoleName::STUDENT],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in([RoleName::ADMIN->value, RoleName::FACULTY->value, RoleName::STUDENT->value])],
            'active' => ['boolean'],
            'send_invite_email' => ['boolean'],
        ];
    }

    private function authorizeUserAccess(): void
    {
        abort_unless(Auth::user()?->can(PermissionName::PLATFORM_MANAGE->value), 403);
    }
}
