<?php

use App\Enums\FirmState;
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
        Schema::create('firms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('course_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('firm_number');
            $table->string('name');
            $table->boolean('is_automated')->default(false);
            $table->integer('engine_seed');
            $table->string('state')->default(FirmState::ACTIVE->value);
            $table->timestamps();

            $table->unique(['course_id', 'firm_number']);
            $table->index(['course_id', 'is_automated']);
            $table->index(['course_id', 'state']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('firms');
    }
};
