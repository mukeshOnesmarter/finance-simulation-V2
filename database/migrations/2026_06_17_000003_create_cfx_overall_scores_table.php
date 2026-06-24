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
        Schema::create('cfx_overall_scores', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('firm_id')->constrained()->cascadeOnDelete();
            $table->decimal('build_score', 8, 4)->nullable();
            $table->decimal('adversarial_score', 8, 4)->nullable();
            $table->decimal('post_bid_score', 8, 4)->nullable();
            $table->decimal('overall_score', 8, 4)->nullable();
            $table->decimal('build_weight', 8, 4)->nullable();
            $table->decimal('adversarial_weight', 8, 4)->nullable();
            $table->decimal('post_bid_weight', 8, 4)->nullable();
            $table->json('score_inputs')->nullable();
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'firm_id'], 'cfx_overall_scores_course_firm_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cfx_overall_scores');
    }
};
