<?php

use App\Enums\CourseState;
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
        Schema::create('courses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('scenario_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('institution_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('primary_faculty_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by_admin_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('session_code', 8)->unique();
            $table->string('join_code', 12)->unique();
            $table->string('state')->default(CourseState::CREATED->value);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('timezone')->default('UTC');
            $table->unsignedInteger('num_quarters');
            $table->unsignedInteger('num_firms');
            $table->unsignedInteger('days_per_quarter')->nullable();
            $table->unsignedInteger('max_students')->nullable();
            $table->decimal('license_fee_per_student_usd', 12, 2)->nullable();
            $table->decimal('total_invoice_usd', 12, 2)->nullable();
            $table->string('payment_mode')->nullable();
            $table->string('payment_status')->nullable();
            $table->boolean('ai_analysis_enabled')->default(false);
            $table->jsonb('industry_config')->default('{}');
            $table->timestamp('deployed_to_faculty_at')->nullable();
            $table->timestamp('deployed_to_students_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'state']);
            $table->index(['scenario_id', 'state']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
