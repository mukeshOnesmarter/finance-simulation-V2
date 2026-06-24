<?php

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
        Schema::create('intrinsic_valuations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('target_firm_id')->constrained('firms')->cascadeOnDelete();
            $table->decimal('baseline_value', 18, 2)->default(0);
            $table->decimal('faculty_adjustment_amount', 18, 2)->nullable()->default(0);
            $table->text('faculty_adjustment_rationale')->nullable();
            $table->decimal('adjusted_value', 18, 2)->nullable();
            $table->json('dcf_inputs_snapshot')->nullable();
            $table->timestamp('computed_at')->nullable();
            $table->timestamp('adjusted_at')->nullable();
            $table->foreignUuid('adjusted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['course_id', 'target_firm_id'], 'intrinsic_valuations_course_target_unique');
            $table->index(['course_id', 'computed_at'], 'intrinsic_valuations_course_computed_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('intrinsic_valuations');
    }
};
