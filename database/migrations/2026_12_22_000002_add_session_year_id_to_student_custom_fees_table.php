<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD_UNIQUE = 'student_custom_fees_student_id_fee_category_id_unique';
    private const NEW_UNIQUE = 'student_custom_fees_stu_cat_sess_unique';
    private const STUDENT_INDEX = 'student_custom_fees_student_id_index';

    /**
     * Add `session_year_id` scoping to `student_custom_fees` (Option A1-2).
     *
     * MySQL 8 FK Safety: adds standalone `student_id` index BEFORE dropping the legacy
     * `UNIQUE(student_id, fee_category_id)` index so the `student_id` FK remains indexed.
     *
     * Deterministic Backfill:
     * - Promoted students' `Monthly Fee` custom rows map to their prior session (e.g., 2026)
     *   so historical records are preserved while stopping carry-over into 2027+.
     * - Non-Monthly Fee waivers (e.g., `Monthly Exam Fee`, `Term Exam Fee`) stay scoped to the
     *   student's current session (e.g., 2027) AND insert a historical copy for the prior session
     *   if one exists.
     */
    public function up(): void
    {
        if (!Schema::hasTable('student_custom_fees')) {
            return;
        }

        // Step 1: Add standalone student_id index (MySQL 8 FK requirement) + nullable session_year_id FK.
        Schema::table('student_custom_fees', function (Blueprint $table): void {
            if (!Schema::hasIndex('student_custom_fees', self::STUDENT_INDEX)) {
                $table->index('student_id', self::STUDENT_INDEX);
            }
            if (!Schema::hasColumn('student_custom_fees', 'session_year_id')) {
                $table->foreignId('session_year_id')
                    ->nullable()
                    ->after('fee_category_id')
                    ->constrained('session_years')
                    ->nullOnDelete();
            }
        });

        // Step 2: Swap unique index BEFORE inserting prior-session audit copies
        // (safe on MySQL 8 because student_custom_fees_student_id_index already protects the FK).
        Schema::table('student_custom_fees', function (Blueprint $table): void {
            if (Schema::hasIndex('student_custom_fees', self::OLD_UNIQUE)) {
                $table->dropUnique(self::OLD_UNIQUE);
            }
            if (!Schema::hasIndex('student_custom_fees', self::NEW_UNIQUE)) {
                $table->unique(['student_id', 'fee_category_id', 'session_year_id'], self::NEW_UNIQUE);
            }
        });

        // Step 3: Deterministic, zero-PII backfill (SQLite + MySQL 8 compatible).
        $monthlyCategoryId = DB::table('fee_categories')
            ->whereRaw('LOWER(TRIM(name)) = ?', ['monthly fee'])
            ->value('id');
        $monthlyCategoryId = $monthlyCategoryId !== null ? (int) $monthlyCategoryId : null;

        $fallbackSessionId = DB::table('session_years')->orderByDesc('id')->value('id');
        $fallbackSessionId = $fallbackSessionId !== null ? (int) $fallbackSessionId : null;

        $rows = DB::table('student_custom_fees')
            ->whereNull('session_year_id')
            ->orderBy('id')
            ->get(['id', 'student_id', 'fee_category_id', 'amount', 'created_at', 'updated_at']);

        if ($rows->isNotEmpty()) {
            $studentIds = $rows->pluck('student_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();

            $studentSessionById = DB::table('students')
                ->whereIn('id', $studentIds)
                ->pluck('session_year_id', 'id')
                ->map(static fn ($v): ?int => $v !== null ? (int) $v : null)
                ->all();

            $historiesByStudent = [];
            if (Schema::hasTable('student_academic_histories')) {
                $historyRows = DB::table('student_academic_histories')
                    ->whereIn('student_id', $studentIds)
                    ->whereNotNull('session_year_id')
                    ->get(['student_id', 'session_year_id']);

                foreach ($historyRows as $hr) {
                    $historiesByStudent[(int) $hr->student_id][] = (int) $hr->session_year_id;
                }
            }

            $now = now();
            foreach ($rows as $row) {
                $studentId = (int) $row->student_id;
                $categoryId = (int) $row->fee_category_id;
                $studentSessionId = $studentSessionById[$studentId] ?? null;

                $priorSessionId = null;
                if ($studentSessionId !== null && !empty($historiesByStudent[$studentId])) {
                    $earlier = array_filter(
                        $historiesByStudent[$studentId],
                        static fn (int $hs): bool => $hs < $studentSessionId
                    );
                    if (!empty($earlier)) {
                        $priorSessionId = max($earlier);
                    }
                }

                $isMonthlyFee = $monthlyCategoryId !== null && $categoryId === $monthlyCategoryId;

                if ($isMonthlyFee) {
                    $targetSessionId = $priorSessionId ?? ($studentSessionId ?? $fallbackSessionId);
                } else {
                    $targetSessionId = $studentSessionId ?? $fallbackSessionId;
                }

                if ($targetSessionId !== null) {
                    DB::table('student_custom_fees')
                        ->where('id', (int) $row->id)
                        ->update(['session_year_id' => $targetSessionId]);
                }

                // Preserve prior-session audit copy for non-Monthly Fee waivers (Exam/Term Fee).
                if (!$isMonthlyFee && $priorSessionId !== null && $targetSessionId !== null && $priorSessionId !== $targetSessionId) {
                    $alreadyExists = DB::table('student_custom_fees')
                        ->where('student_id', $studentId)
                        ->where('fee_category_id', $categoryId)
                        ->where('session_year_id', $priorSessionId)
                        ->exists();

                    if (!$alreadyExists) {
                        DB::table('student_custom_fees')->insert([
                            'student_id' => $studentId,
                            'fee_category_id' => $categoryId,
                            'session_year_id' => $priorSessionId,
                            'amount' => $row->amount,
                            'created_at' => $row->created_at ?? $now,
                            'updated_at' => $row->updated_at ?? $now,
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Reverse session scoping by keeping the latest session's row per (student_id, fee_category_id).
     */
    public function down(): void
    {
        if (!Schema::hasTable('student_custom_fees')) {
            return;
        }

        if (Schema::hasColumn('student_custom_fees', 'session_year_id')) {
            $allRows = DB::table('student_custom_fees')
                ->select(['id', 'student_id', 'fee_category_id', 'session_year_id'])
                ->orderBy('student_id')
                ->orderBy('fee_category_id')
                ->orderByRaw('COALESCE(session_year_id, 0) DESC')
                ->orderByDesc('id')
                ->get();

            $seenKeys = [];
            $deleteIds = [];
            foreach ($allRows as $row) {
                $key = "{$row->student_id}:{$row->fee_category_id}";
                if (isset($seenKeys[$key])) {
                    $deleteIds[] = (int) $row->id;
                } else {
                    $seenKeys[$key] = true;
                }
            }

            if (!empty($deleteIds)) {
                foreach (array_chunk($deleteIds, 500) as $chunk) {
                    DB::table('student_custom_fees')->whereIn('id', $chunk)->delete();
                }
            }
        }

        Schema::table('student_custom_fees', function (Blueprint $table): void {
            if (Schema::hasIndex('student_custom_fees', self::NEW_UNIQUE)) {
                $table->dropUnique(self::NEW_UNIQUE);
            }
            if (!Schema::hasIndex('student_custom_fees', self::OLD_UNIQUE)) {
                $table->unique(['student_id', 'fee_category_id'], self::OLD_UNIQUE);
            }
        });

        Schema::table('student_custom_fees', function (Blueprint $table): void {
            if (Schema::hasColumn('student_custom_fees', 'session_year_id')) {
                $table->dropForeign(['session_year_id']);
                $table->dropColumn('session_year_id');
            }
            if (Schema::hasIndex('student_custom_fees', self::STUDENT_INDEX)) {
                $table->dropIndex(self::STUDENT_INDEX);
            }
        });
    }
};
