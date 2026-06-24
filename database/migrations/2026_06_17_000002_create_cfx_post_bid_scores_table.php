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
        Schema::create('cfx_post_bid_scores', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_quarter_id')->constrained('course_quarters')->cascadeOnDelete();
            $table->foreignUuid('firm_id')->constrained()->cascadeOnDelete();
            $table->decimal('operational_score', 8, 4)->nullable();
            $table->decimal('capital_structure_score', 8, 4)->nullable();
            $table->decimal('composite_score', 8, 4)->nullable();
            $table->decimal('current_ratio_score', 8, 4)->nullable();
            $table->decimal('debt_to_equity_score', 8, 4)->nullable();
            $table->decimal('interest_coverage_score', 8, 4)->nullable();
            $table->decimal('operating_margin_score', 8, 4)->nullable();
            $table->decimal('cash_coverage_score', 8, 4)->nullable();
            $table->json('score_inputs')->nullable();
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'course_quarter_id', 'firm_id'], 'cfx_post_bid_scores_course_quarter_firm_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cfx_post_bid_scores');
    }
};
