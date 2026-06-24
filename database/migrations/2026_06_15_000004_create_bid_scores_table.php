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
        Schema::create('bid_scores', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('bid_id')->unique()->constrained('acquisition_bids')->cascadeOnDelete();
            $table->decimal('proximity_score', 8, 4)->nullable();
            $table->decimal('reasoning_quality_score', 8, 4)->nullable();
            $table->decimal('composite_score', 8, 4)->nullable();
            $table->decimal('proximity_weight', 8, 4)->nullable();
            $table->decimal('reasoning_weight', 8, 4)->nullable();
            $table->json('reasoning_grades_by_section')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->foreignUuid('graded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bid_scores');
    }
};
