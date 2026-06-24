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
        Schema::create('course_quarter_decisions_enabled', function (Blueprint $table) {

    $table->id();

    $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();

    $table->unsignedInteger('quarter_number');

    $table->unsignedBigInteger('scenario_decision_category_id');

    $table->foreign(

        'scenario_decision_category_id',

        'cqde_sdc_fk'

    )->references('id')

     ->on('scenario_decision_categories')

     ->restrictOnDelete();

    $table->boolean('enabled')->default(true);

    $table->boolean('read_only')->default(false);

    $table->timestamps();

    $table->unique(

        ['course_id', 'quarter_number', 'scenario_decision_category_id'],

        'course_quarter_decisions_enabled_unique'

    );

    $table->index(['course_id', 'quarter_number']);

});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_quarter_decisions_enabled');
    }
};
