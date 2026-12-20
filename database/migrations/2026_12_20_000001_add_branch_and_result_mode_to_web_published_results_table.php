<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('web_published_results')) {
            return;
        }

        $driver = DB::getDriverName();

        // 1. Add nullable `branch_id` and `result_mode` columns idempotently
        Schema::table('web_published_results', function (Blueprint $table): void {
            if (!Schema::hasColumn('web_published_results', 'branch_id')) {
                $table->unsignedBigInteger('branch_id')->nullable()->after('id');
            }

            if (!Schema::hasColumn('web_published_results', 'result_mode')) {
                $table->string('result_mode', 16)->default('single')->after('class_id');
            }
        });

        // 2. Backfill existing rows cleanly to Jalalpur Branch (id=3) / first branch
        //    and auto-classify Annual/Final/3rd exams as `combined`
        $defaultBranchId = DB::table('branches')->where('id', 3)->value('id')
            ?? DB::table('branches')->whereRaw('LOWER(branch_name) LIKE ?', ['%jalalpur%'])->orderBy('id')->value('id')
            ?? DB::table('branches')->orderBy('id')->value('id');

        if ($defaultBranchId !== null) {
            DB::table('web_published_results')
                ->whereNull('branch_id')
                ->update(['branch_id' => (int) $defaultBranchId]);
        }

        $examIds = DB::table('web_published_results')
            ->distinct()
            ->pluck('exam_id')
            ->filter()
            ->all();

        if (!empty($examIds)) {
            $exams = DB::table('exams')
                ->whereIn('id', $examIds)
                ->get(['id', 'name']);

            foreach ($exams as $exam) {
                if (preg_match('/\b(annual|final|3rd|third)\b/i', (string) ($exam->name ?? '')) === 1) {
                    DB::table('web_published_results')
                        ->where('exam_id', (int) $exam->id)
                        ->update(['result_mode' => 'combined']);
                }
            }
        }

        $hasNullBranch = DB::table('web_published_results')->whereNull('branch_id')->exists();

        // 3. Index & FK swap (MySQL error-1553 safe: ensure standalone index on exam_id before dropping old unique)
        if ($driver === 'mysql' || $driver === 'mariadb') {
            if (!$this->mysqlIndexExists('web_published_results', 'web_published_results_exam_id_idx')) {
                Schema::table('web_published_results', function (Blueprint $table): void {
                    $table->index('exam_id', 'web_published_results_exam_id_idx');
                });
            }

            if ($this->mysqlIndexExists('web_published_results', 'web_published_results_exam_class_unique')) {
                Schema::table('web_published_results', function (Blueprint $table): void {
                    $table->dropUnique('web_published_results_exam_class_unique');
                });
            }

            if (!$hasNullBranch) {
                DB::statement('ALTER TABLE `web_published_results` MODIFY `branch_id` BIGINT UNSIGNED NOT NULL');
            }

            if (!$this->mysqlForeignKeyExists('web_published_results', 'web_published_results_branch_id_foreign')) {
                Schema::table('web_published_results', function (Blueprint $table): void {
                    $table->foreign('branch_id', 'web_published_results_branch_id_foreign')
                        ->references('id')
                        ->on('branches')
                        ->cascadeOnDelete();
                });
            }

            if (!$this->mysqlIndexExists('web_published_results', 'web_published_results_branch_exam_class_unique')) {
                Schema::table('web_published_results', function (Blueprint $table): void {
                    $table->unique(
                        ['branch_id', 'exam_id', 'class_id'],
                        'web_published_results_branch_exam_class_unique'
                    );
                });
            }

            if (!$this->mysqlIndexExists('web_published_results', 'web_published_results_branch_published_idx')) {
                Schema::table('web_published_results', function (Blueprint $table): void {
                    $table->index(
                        ['branch_id', 'is_published'],
                        'web_published_results_branch_published_idx'
                    );
                });
            }
        } else {
            // SQLite & other drivers (PHPUnit `:memory:` compatibility)
            if (!$hasNullBranch) {
                Schema::table('web_published_results', function (Blueprint $table): void {
                    $table->unsignedBigInteger('branch_id')->nullable(false)->change();
                });
            }

            Schema::table('web_published_results', function (Blueprint $table): void {
                $table->dropUnique('web_published_results_exam_class_unique');
                $table->foreign('branch_id', 'web_published_results_branch_id_foreign')
                    ->references('id')
                    ->on('branches')
                    ->cascadeOnDelete();
                $table->unique(
                    ['branch_id', 'exam_id', 'class_id'],
                    'web_published_results_branch_exam_class_unique'
                );
                $table->index(
                    ['branch_id', 'is_published'],
                    'web_published_results_branch_published_idx'
                );
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('web_published_results')) {
            return;
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            if ($this->mysqlForeignKeyExists('web_published_results', 'web_published_results_branch_id_foreign')) {
                Schema::table('web_published_results', function (Blueprint $table): void {
                    $table->dropForeign('web_published_results_branch_id_foreign');
                });
            }

            if ($this->mysqlIndexExists('web_published_results', 'web_published_results_branch_exam_class_unique')) {
                Schema::table('web_published_results', function (Blueprint $table): void {
                    $table->dropUnique('web_published_results_branch_exam_class_unique');
                });
            }

            if ($this->mysqlIndexExists('web_published_results', 'web_published_results_branch_published_idx')) {
                Schema::table('web_published_results', function (Blueprint $table): void {
                    $table->dropIndex('web_published_results_branch_published_idx');
                });
            }

            if (!$this->mysqlIndexExists('web_published_results', 'web_published_results_exam_class_unique')) {
                $hasDuplicates = DB::table('web_published_results')
                    ->select('exam_id', 'class_id')
                    ->groupBy('exam_id', 'class_id')
                    ->havingRaw('COUNT(*) > 1')
                    ->exists();

                if (!$hasDuplicates) {
                    Schema::table('web_published_results', function (Blueprint $table): void {
                        $table->unique(['exam_id', 'class_id'], 'web_published_results_exam_class_unique');
                    });
                }
            }

            if ($this->mysqlIndexExists('web_published_results', 'web_published_results_exam_id_idx')) {
                Schema::table('web_published_results', function (Blueprint $table): void {
                    $table->dropIndex('web_published_results_exam_id_idx');
                });
            }

            Schema::table('web_published_results', function (Blueprint $table): void {
                if (Schema::hasColumn('web_published_results', 'result_mode')) {
                    $table->dropColumn('result_mode');
                }
                if (Schema::hasColumn('web_published_results', 'branch_id')) {
                    $table->dropColumn('branch_id');
                }
            });
        } else {
            Schema::table('web_published_results', function (Blueprint $table): void {
                $table->dropForeign('web_published_results_branch_id_foreign');
                $table->dropUnique('web_published_results_branch_exam_class_unique');
                $table->dropIndex('web_published_results_branch_published_idx');
                $table->unique(['exam_id', 'class_id'], 'web_published_results_exam_class_unique');
                if (Schema::hasColumn('web_published_results', 'result_mode')) {
                    $table->dropColumn('result_mode');
                }
                if (Schema::hasColumn('web_published_results', 'branch_id')) {
                    $table->dropColumn('branch_id');
                }
            });
        }
    }

    private function mysqlIndexExists(string $table, string $indexName): bool
    {
        $database = DB::getDatabaseName();

        $rows = DB::select(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$database, $table, $indexName]
        );

        return !empty($rows);
    }

    private function mysqlForeignKeyExists(string $table, string $constraintName): bool
    {
        $database = DB::getDatabaseName();

        $rows = DB::select(
            'SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = ? LIMIT 1',
            [$database, $table, $constraintName, 'FOREIGN KEY']
        );

        return !empty($rows);
    }
};
