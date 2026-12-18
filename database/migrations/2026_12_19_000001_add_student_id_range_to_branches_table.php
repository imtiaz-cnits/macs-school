<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            if (!Schema::hasColumn('branches', 'student_id_start')) {
                $table->unsignedInteger('student_id_start')->nullable()->after('branch_name');
            }
            if (!Schema::hasColumn('branches', 'student_id_end')) {
                $table->unsignedInteger('student_id_end')->nullable()->after('student_id_start');
            }
        });

        // Safe conditional backfill for existing known branches without overwriting explicit ranges.
        DB::table('branches')
            ->whereNull('student_id_start')
            ->whereNull('student_id_end')
            ->where(function ($query) {
                $query->where('id', 3)
                    ->orWhereRaw('LOWER(branch_name) LIKE ?', ['%jalalpur%']);
            })
            ->update([
                'student_id_start' => 1,
                'student_id_end'   => 4999,
            ]);

        DB::table('branches')
            ->whereNull('student_id_start')
            ->whereNull('student_id_end')
            ->where(function ($query) {
                $query->where('id', 4)
                    ->orWhereRaw('LOWER(branch_name) LIKE ?', ['%ekdant%']);
            })
            ->update([
                'student_id_start' => 5001,
                'student_id_end'   => 9999,
            ]);
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $columnsToDrop = [];
            if (Schema::hasColumn('branches', 'student_id_start')) {
                $columnsToDrop[] = 'student_id_start';
            }
            if (Schema::hasColumn('branches', 'student_id_end')) {
                $columnsToDrop[] = 'student_id_end';
            }
            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
