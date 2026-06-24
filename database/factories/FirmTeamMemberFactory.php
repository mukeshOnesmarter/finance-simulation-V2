<?php

namespace Database\Factories;

use App\Enums\FirmTeamRole;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\FirmTeamMember>
 */
class FirmTeamMemberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'firm_id' => Firm::factory(),
            'user_id' => User::factory(),
            'role_in_firm' => FirmTeamRole::MEMBER,
            'assigned_at' => now(),
            'assigned_by_faculty_id' => User::factory(),
            'active' => true,
            'removed_at' => null,
            'removed_by_faculty_id' => null,
            'removal_reason' => null,
        ];
    }

    public function role(FirmTeamRole $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role_in_firm' => $role,
        ]);
    }

    public function assignedBy(User $faculty): static
    {
        return $this->state(fn (array $attributes) => [
            'assigned_by_faculty_id' => $faculty->id,
        ]);
    }
}
