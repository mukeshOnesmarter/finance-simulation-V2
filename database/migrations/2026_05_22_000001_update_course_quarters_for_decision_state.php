<?php

use App\Enums\CourseQuarterState;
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
        Schema::table('course_quarters', function (Blueprint $table): void {
            $table->string('state')->default(CourseQuarterState::LOCKED->value)->change();

            if (! Schema::hasColumn('course_quarters', 'opened_by_faculty_id')) {
                $table->foreignUuid('opened_by_faculty_id')
                    ->nullable()
                    ->after('opened_at')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('course_quarters', 'closed_by_faculty_id')) {
                $table->foreignUuid('closed_by_faculty_id')
                    ->nullable()
                    ->after('closed_at')
                    ->constrained('users')
                    ->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_quarters', function (Blueprint $table): void {
            $table->string('state')->default(CourseQuarterState::PENDING->value)->change();

            if (Schema::hasColumn('course_quarters', 'opened_by_faculty_id')) {
                $table->dropForeign(['opened_by_faculty_id']);
                $table->dropColumn('opened_by_faculty_id');
            }

            if (Schema::hasColumn('course_quarters', 'closed_by_faculty_id')) {
                $table->dropForeign(['closed_by_faculty_id']);
                $table->dropColumn('closed_by_faculty_id');
            }
        });
    }
};
