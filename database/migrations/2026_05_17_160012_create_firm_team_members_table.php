<?php

use App\Enums\FirmTeamRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('firm_team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('firm_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->string('role_in_firm')->default(FirmTeamRole::MEMBER->value);
            $table->timestamp('assigned_at')->nullable();
            $table->foreignUuid('assigned_by_faculty_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['firm_id', 'user_id']);
            $table->index(['user_id', 'active']);
            $table->index(['firm_id', 'role_in_firm']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('firm_team_members');
    }
};
