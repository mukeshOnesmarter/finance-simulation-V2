<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->timestamp('superseded_at')->nullable()->after('sent_by_faculty_id');
            $table->foreignId('superseded_by_invitation_id')
                ->nullable()
                ->after('superseded_at')
                ->constrained('invitations')
                ->nullOnDelete();

            $table->index(['course_id', 'email', 'superseded_at']);
        });
    }

    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->dropIndex(['course_id', 'email', 'superseded_at']);
            $table->dropConstrainedForeignId('superseded_by_invitation_id');
            $table->dropColumn('superseded_at');
        });
    }
};
