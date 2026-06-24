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
        Schema::create('scenario_kpi_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scenario_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('display_name');
            $table->string('balanced_scorecard_category');
            $table->text('calculation_formula')->nullable();
            $table->string('display_format')->nullable();
            $table->decimal('weight_in_composite', 8, 4)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('tooltip_text')->nullable();
            $table->boolean('active')->default(true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scenario_kpi_definitions');
    }
};
