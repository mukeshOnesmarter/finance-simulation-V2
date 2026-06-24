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
        Schema::create('firm_quarter_decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('course_quarter_id');
            $table->foreignUuid('firm_id')->constrained()->cascadeOnDelete();
            $table->string('category');

            $table->json('decisions')->nullable();

            $table->timestamp('submitted_at')->nullable();
            $table->foreignUuid('submitted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->foreign('course_quarter_id')->references('id')->on('course_quarters')->cascadeOnDelete();
            $table->unique(['course_quarter_id', 'firm_id', 'category']);
            $table->index(['firm_id', 'course_quarter_id']);
            $table->index('category');
            $table->index('submitted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('firm_quarter_decisions');
    }
};
