<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table): void {
            if (!Schema::hasColumn('teachers', 'name')) {
                $table->string('name', 255)->nullable()->after('user_id');
            }
            if (!Schema::hasColumn('teachers', 'email')) {
                $table->string('email', 255)->nullable()->after('name');
            }
            if (!Schema::hasColumn('teachers', 'custom_in_time')) {
                $table->time('custom_in_time')->nullable()->after('shift_id');
            }
            if (!Schema::hasColumn('teachers', 'custom_out_time')) {
                $table->time('custom_out_time')->nullable()->after('custom_in_time');
            }
            if (!Schema::hasColumn('teachers', 'custom_late_time_end')) {
                $table->time('custom_late_time_end')->nullable()->after('custom_out_time');
            }
        });

        // Backfill teachers.name and teachers.email from linked users rows.
        $existingTeachers = DB::table('teachers')->select('id', 'user_id', 'name', 'email')->get();
        $userIds = $existingTeachers->pluck('user_id')->filter()->unique()->values()->all();
        $usersById = empty($userIds)
            ? collect()
            : DB::table('users')->whereIn('id', $userIds)->get(['id', 'name', 'email'])->keyBy('id');

        foreach ($existingTeachers as $row) {
            $user = $row->user_id ? $usersById->get($row->user_id) : null;
            $resolvedName = trim((string) ($row->name ?? ''));
            if ($resolvedName === '') {
                $resolvedName = trim((string) ($user->name ?? '')) ?: ('Staff #' . $row->id);
            }

            $updates = ['name' => $resolvedName];
            if (($row->email === null || trim((string) $row->email) === '') && $user && !empty($user->email)) {
                $updates['email'] = trim((string) $user->email);
            }

            DB::table('teachers')->where('id', $row->id)->update($updates);
        }

        // Make name NOT NULL and user_id NULLABLE with ON DELETE SET NULL (preserving UNIQUE on user_id).
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `teachers` MODIFY `name` VARCHAR(255) NOT NULL');

            $fkExists = DB::selectOne(
                "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teachers'
                 AND CONSTRAINT_NAME = 'teachers_user_id_foreign' AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
            );
            if ($fkExists) {
                DB::statement('ALTER TABLE `teachers` DROP FOREIGN KEY `teachers_user_id_foreign`');
            }

            DB::statement('ALTER TABLE `teachers` MODIFY `user_id` BIGINT UNSIGNED NULL');
            DB::statement(
                'ALTER TABLE `teachers` ADD CONSTRAINT `teachers_user_id_foreign`
                 FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL'
            );
        } else {
            Schema::table('teachers', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
            });

            Schema::table('teachers', function (Blueprint $table): void {
                $table->string('name', 255)->nullable(false)->change();
                $table->unsignedBigInteger('user_id')->nullable()->change();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        $nullUserCount = DB::table('teachers')->whereNull('user_id')->count();
        if ($nullUserCount > 0) {
            throw new \RuntimeException(
                "Cannot rollback: {$nullUserCount} teacher/staff record(s) have user_id = NULL."
            );
        }

        if (DB::getDriverName() === 'mysql') {
            $fkExists = DB::selectOne(
                "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teachers'
                 AND CONSTRAINT_NAME = 'teachers_user_id_foreign' AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
            );
            if ($fkExists) {
                DB::statement('ALTER TABLE `teachers` DROP FOREIGN KEY `teachers_user_id_foreign`');
            }

            DB::statement('ALTER TABLE `teachers` MODIFY `user_id` BIGINT UNSIGNED NOT NULL');
            DB::statement(
                'ALTER TABLE `teachers` ADD CONSTRAINT `teachers_user_id_foreign`
                 FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE'
            );
        } else {
            Schema::table('teachers', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
            });
            Schema::table('teachers', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        Schema::table('teachers', function (Blueprint $table): void {
            $drops = [];
            foreach (['custom_late_time_end', 'custom_out_time', 'custom_in_time', 'email', 'name'] as $col) {
                if (Schema::hasColumn('teachers', $col)) {
                    $drops[] = $col;
                }
            }
            if (!empty($drops)) {
                $table->dropColumn($drops);
            }
        });
    }
};
