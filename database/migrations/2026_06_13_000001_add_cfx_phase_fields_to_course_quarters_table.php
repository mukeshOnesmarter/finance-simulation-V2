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
        Schema::table('course_quarters', function (Blueprint $table) {
            $table->string('phase')->nullable()->after('state');
            $table->boolean('is_build_phase_final')->default(false)->after('phase');
            $table->boolean('is_adversarial_phase_final')->default(false)->after('is_build_phase_final');
            $table->boolean('is_post_bid_phase_final')->default(false)->after('is_adversarial_phase_final');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_quarters', function (Blueprint $table) {
            $table->dropColumn([
                'phase',
                'is_build_phase_final',
                'is_adversarial_phase_final',
                'is_post_bid_phase_final',
            ]);
        });
    }
};
