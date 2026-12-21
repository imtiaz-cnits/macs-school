<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive, reversible enhancement to `student_academic_histories`:
     * - nullable `branch_id` and `shift_id` (existing rows remain seamless via COALESCE fallback)
     * - composite index `(session_year_id, class_id, section_id)` for fast historical cohort lookup
     * - unique constraint `(student_id, session_year_id, class_id)` (verified 0 dupes on local & live SQL dump)
     */
    public function up(): void
    {
        if (!Schema::hasTable('student_academic_histories')) {
            return;
        }

        Schema::table('student_academic_histories', function (Blueprint $table): void {
            if (!Schema::hasColumn('student_academic_histories', 'branch_id')) {
                $table->unsignedBigInteger('branch_id')->nullable()->after('section_id');
                $table->foreign('branch_id', 'sah_branch_id_foreign')
                    ->references('id')
                    ->on('branches')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('student_academic_histories', 'shift_id')) {
                $table->unsignedBigInteger('shift_id')->nullable()->after('branch_id');
                $table->foreign('shift_id', 'sah_shift_id_foreign')
                    ->references('id')
                    ->on('shifts')
                    ->nullOnDelete();
            }

            $table->index(
                ['session_year_id', 'class_id', 'section_id'],
                'idx_sah_session_class_section'
            );

            $table->unique(
                ['student_id', 'session_year_id', 'class_id'],
                'uq_sah_student_session_class'
            );
        });
    }

    /**
     * Reverse the migrations cleanly on both MySQL 8 and SQLite.
     */
    public function down(): void
    {
        if (!Schema::hasTable('student_academic_histories')) {
            return;
        }

        Schema::table('student_academic_histories', function (Blueprint $table): void {
            $table->dropUnique('uq_sah_student_session_class');
            $table->dropIndex('idx_sah_session_class_section');

            if (Schema::hasColumn('student_academic_histories', 'shift_id')) {
                $table->dropForeign('sah_shift_id_foreign');
                $table->dropColumn('shift_id');
            }

            if (Schema::hasColumn('student_academic_histories', 'branch_id')) {
                $table->dropForeign('sah_branch_id_foreign');
                $table->dropColumn('branch_id');
            }
        });
    }
};
