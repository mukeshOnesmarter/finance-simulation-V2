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
        Schema::create('institutions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('contact_email')->nullable();
            $table->text('billing_address')->nullable();
            $table->string('billing_contact_name')->nullable();
            $table->string('timezone')->default('UTC');
            $table->string('default_currency')->default('USD');
            $table->boolean('active')->default(true);
            $table->timestamps();

            // PostgreSQL partial unique enforcement for active names can be hardened later.
            $table->index('active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('institutions');
    }
};
