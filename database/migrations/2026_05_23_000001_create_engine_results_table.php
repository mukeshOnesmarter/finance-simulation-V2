<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('engine_results', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('course_quarter_id');
            $table->foreignUuid('firm_id')->constrained()->cascadeOnDelete();

            $table->json('results')->nullable();

            $table->timestamp('generated_at');
            $table->foreignUuid('generated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('course_quarter_id')->references('id')->on('course_quarters')->cascadeOnDelete();
            $table->unique(['course_quarter_id', 'firm_id']);
            $table->index(['firm_id', 'course_quarter_id']);
            $table->index('generated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('engine_results');
    }
};