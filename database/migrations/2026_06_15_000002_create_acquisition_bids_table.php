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
        Schema::create('acquisition_bids', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bidding_firm_id')->constrained('firms')->cascadeOnDelete();
            $table->foreignUuid('target_firm_id')->nullable()->constrained('firms')->nullOnDelete();
            $table->decimal('bid_amount', 15, 2)->nullable();
            $table->string('financing_method')->nullable();
            $table->text('reasoning_weakness_signals')->nullable();
            $table->text('reasoning_hidden_value')->nullable();
            $table->text('reasoning_accounting_elections')->nullable();
            $table->text('reasoning_valuation_method')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignUuid('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'bidding_firm_id'], 'acquisition_bids_course_bidding_unique');
            $table->index(['course_id', 'target_firm_id'], 'acquisition_bids_course_target_idx');
            $table->index(['course_id', 'locked_at'], 'acquisition_bids_course_locked_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('acquisition_bids');
    }
};
