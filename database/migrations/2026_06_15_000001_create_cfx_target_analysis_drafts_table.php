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
        Schema::create('cfx_target_analysis_drafts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('viewer_firm_id')->constrained('firms')->cascadeOnDelete();
            $table->foreignUuid('target_firm_id')->constrained('firms')->cascadeOnDelete();
            $table->json('analysis')->nullable();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['course_id', 'viewer_firm_id', 'target_firm_id'], 'cfx_target_analysis_unique');
            $table->index(['course_id', 'viewer_firm_id'], 'cfx_target_analysis_viewer_idx');
            $table->index(['course_id', 'target_firm_id'], 'cfx_target_analysis_target_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cfx_target_analysis_drafts');
    }
};
