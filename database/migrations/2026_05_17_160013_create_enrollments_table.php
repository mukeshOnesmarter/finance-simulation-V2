<?php

use App\Enums\EnrollmentState;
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
        Schema::create('enrollments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('state')->default(EnrollmentState::INVITED->value);
            $table->timestamp('invited_at')->nullable();
            $table->foreignUuid('invited_by_faculty_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('registered_at')->nullable();
            $table->foreignUuid('assigned_to_firm_id')->nullable()->constrained('firms')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->decimal('payment_amount', 12, 2)->nullable();
            $table->timestamps();

            $table->index(['course_id', 'state']);
            $table->index(['user_id', 'state']);
            $table->index('assigned_to_firm_id');
            // Phase 2 hardening: add PostgreSQL partial unique index on (course_id, user_id) where user_id is not null.
            $table->index(['course_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
