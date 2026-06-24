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
        Schema::create('cfx_financing_impacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_quarter_id')->constrained('course_quarters')->cascadeOnDelete();
            $table->foreignUuid('acquisition_bid_id')->constrained('acquisition_bids')->cascadeOnDelete();
            $table->foreignUuid('firm_id')->constrained('firms')->cascadeOnDelete();
            $table->string('financing_method')->nullable();
            $table->decimal('bid_amount', 15, 2)->default(0);
            $table->decimal('cash_before', 15, 2)->nullable();
            $table->decimal('cash_after', 15, 2)->nullable();
            $table->decimal('current_debt_before', 15, 2)->nullable();
            $table->decimal('current_debt_after', 15, 2)->nullable();
            $table->decimal('long_term_debt_before', 15, 2)->nullable();
            $table->decimal('long_term_debt_after', 15, 2)->nullable();
            $table->decimal('common_equity_before', 15, 2)->nullable();
            $table->decimal('common_equity_after', 15, 2)->nullable();
            $table->decimal('auto_draw_amount', 15, 2)->default(0);
            $table->boolean('distress_mode')->default(false);
            $table->timestamp('applied_at')->nullable();
            $table->foreignUuid('applied_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['course_id', 'course_quarter_id', 'acquisition_bid_id', 'firm_id'],
                'cfx_financing_impacts_unique_application'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cfx_financing_impacts');
    }
};
