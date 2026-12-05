<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('student_attendance_schedule_slots')
            && !Schema::hasColumn('student_attendance_schedule_slots', 'check_out_end')
        ) {
            Schema::table('student_attendance_schedule_slots', function (Blueprint $table) {
                $table->time('check_out_end')->nullable()->after('check_out_from');
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('student_attendance_schedule_slots')
            && Schema::hasColumn('student_attendance_schedule_slots', 'check_out_end')
        ) {
            Schema::table('student_attendance_schedule_slots', function (Blueprint $table) {
                $table->dropColumn('check_out_end');
            });
        }
    }
};
