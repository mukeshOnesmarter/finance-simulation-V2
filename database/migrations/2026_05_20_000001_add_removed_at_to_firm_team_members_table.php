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
        Schema::table('firm_team_members', function (Blueprint $table) {
            $table->timestamp('removed_at')->nullable()->after('active');
            $table->foreignUuid('removed_by_faculty_id')
                ->nullable()
                ->after('removed_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->text('removal_reason')->nullable()->after('removed_by_faculty_id');

            $table->index(['firm_id', 'active', 'removed_at']);
            $table->index(['user_id', 'active', 'removed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('firm_team_members', function (Blueprint $table) {
            $table->dropIndex(['firm_id', 'active', 'removed_at']);
            $table->dropIndex(['user_id', 'active', 'removed_at']);
            $table->dropForeign(['removed_by_faculty_id']);
            $table->dropColumn(['removed_at', 'removed_by_faculty_id', 'removal_reason']);
        });
    }
};
