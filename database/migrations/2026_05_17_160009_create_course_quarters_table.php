<?php

use App\Enums\CourseQuarterState;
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
        Schema::create('course_quarters', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quarter_number');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('state')->default(CourseQuarterState::PENDING->value);
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('decision_deadline_at')->nullable();
            $table->timestamp('certification_deadline_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->foreignUuid('closed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('close_reason')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'quarter_number']);
            $table->index(['course_id', 'state']);
            $table->index('decision_deadline_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_quarters');
    }
};
