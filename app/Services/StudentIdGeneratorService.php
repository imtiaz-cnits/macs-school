<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Student;
use Illuminate\Validation\ValidationException;

class StudentIdGeneratorService
{
    public const DEFAULT_BLOCK_SIZE = 5000;
    public const LEGACY_MINIMUM_SERIAL = 539;
    public const MAX_SERIAL = 99999;

    /**
     * Resolve canonical 2-character MACS class code for Student ID prefixes (`YYMMCCSSSSS`).
     */
    public function resolveClassCode(string $className): string
    {
        $nameLower = strtolower(trim($className));

        if ($nameLower === '') {
            return 'XX';
        }

        if (str_contains($nameLower, 'ten') || preg_match('/\b10\b/', $nameLower) === 1) {
            return '10';
        }
        if (str_contains($nameLower, 'one') || preg_match('/\b1\b/', $nameLower) === 1) {
            return '01';
        }
        if (str_contains($nameLower, 'two') || preg_match('/\b2\b/', $nameLower) === 1) {
            return '02';
        }
        if (str_contains($nameLower, 'three') || preg_match('/\b3\b/', $nameLower) === 1) {
            return '03';
        }
        if (str_contains($nameLower, 'four') || preg_match('/\b4\b/', $nameLower) === 1) {
            return '04';
        }
        if (str_contains($nameLower, 'five') || preg_match('/\b5\b/', $nameLower) === 1) {
            return '05';
        }
        if (str_contains($nameLower, 'six') || preg_match('/\b6\b/', $nameLower) === 1) {
            return '06';
        }
        if (str_contains($nameLower, 'seven') || preg_match('/\b7\b/', $nameLower) === 1) {
            return '07';
        }
        if (str_contains($nameLower, 'eight') || preg_match('/\b8\b/', $nameLower) === 1) {
            return '08';
        }
        if (str_contains($nameLower, 'nine') || preg_match('/\b9\b/', $nameLower) === 1) {
            return '09';
        }
        if (str_contains($nameLower, 'nursery')) {
            return '0N';
        }
        if (str_contains($nameLower, 'play')) {
            return '0P';
        }
        if (str_contains($nameLower, 'baby')) {
            return '0B';
        }

        $clean = trim((string) preg_replace('/[^a-zA-Z0-9\s]/', '', $className));
        if ($clean === '') {
            return 'XX';
        }

        $words = preg_split('/\s+/', $clean) ?: [];
        if (count($words) === 1) {
            return strtoupper(str_pad(substr($words[0], 0, 2), 2, 'X'));
        }

        $initials = '';
        foreach ($words as $word) {
            if ($word !== '') {
                $initials .= $word[0];
            }
        }

        return strtoupper(str_pad(substr($initials, 0, 2), 2, 'X'));
    }

    /**
     * Suggest the next clean non-overlapping serial block for a new branch.
     * Example progression (blockSize = 5000): 1..4999 -> 5001..9999 -> 10001..14999 -> 15001..19999.
     *
     * @return array{start: int, end: int}
     */
    public function suggestNextBranchRange(int $blockSize = self::DEFAULT_BLOCK_SIZE): array
    {
        $blockSize = max(100, $blockSize);
        $maxEnd = Branch::query()->whereNotNull('student_id_end')->max('student_id_end');

        if ($maxEnd === null) {
            return [
                'start' => 1,
                'end'   => min(self::MAX_SERIAL, $blockSize - 1),
            ];
        }

        $maxEndInt = (int) $maxEnd;
        $nextBlockIndex = (int) floor(max(0, $maxEndInt - 1) / $blockSize) + 1;
        $start = ($nextBlockIndex * $blockSize) + 1;
        $end = (($nextBlockIndex + 1) * $blockSize) - 1;

        if ($start > self::MAX_SERIAL) {
            $start = min(self::MAX_SERIAL, $maxEndInt + 1);
            $end = self::MAX_SERIAL;
        } else {
            $end = min(self::MAX_SERIAL, $end);
        }

        return [
            'start' => $start,
            'end'   => max($start, $end),
        ];
    }

    /**
     * Extract the trailing 5-digit serial ONLY if the identity is an exact 11-character MACS ID
     * whose numeric tail falls strictly inside [$rangeStart, $rangeEnd].
     * Guarantees immunity to out-of-range legacy typo IDs.
     */
    public function extractSerialIfInRange(string $studentIdentity, int $rangeStart, int $rangeEnd): ?int
    {
        $trimmed = trim($studentIdentity);
        if (strlen($trimmed) !== 11) {
            return null;
        }

        $tail = substr($trimmed, -5);
        if (!ctype_digit($tail)) {
            return null;
        }

        $serial = (int) $tail;

        return ($serial >= $rangeStart && $serial <= $rangeEnd) ? $serial : null;
    }

    /**
     * Preview the next serial number for UI display (`/ajax/students/next-serial`).
     * Preserves exact legacy fallback when `$branchId` is omitted or the branch has no range configured.
     *
     * @return array{
     *     nextSerial: int,
     *     paddedSerial: string,
     *     rangeStart: int|null,
     *     rangeEnd: int|null,
     *     exhausted: bool,
     *     remaining: int|null,
     *     branchId: int|null
     * }
     */
    public function previewNextSerial(?int $branchId = null): array
    {
        $branch = $branchId !== null && $branchId > 0
            ? Branch::query()->find($branchId)
            : null;

        if ($branch !== null && $branch->student_id_start !== null) {
            $start = (int) $branch->student_id_start;
            $end = $branch->student_id_end !== null ? (int) $branch->student_id_end : self::MAX_SERIAL;

            $maxInRange = $this->findMaxSerialInRange($start, $end, false);
            $nextSerial = max($maxInRange, $start - 1) + 1;
            $exhausted = $nextSerial > $end;

            return [
                'nextSerial'   => $nextSerial,
                'paddedSerial' => str_pad((string) $nextSerial, 5, '0', STR_PAD_LEFT),
                'rangeStart'   => $start,
                'rangeEnd'     => $end,
                'exhausted'    => $exhausted,
                'remaining'    => $exhausted ? 0 : max(0, $end - $nextSerial + 1),
                'branchId'     => (int) $branch->id,
            ];
        }

        $legacyNext = max(self::LEGACY_MINIMUM_SERIAL, Student::query()->count() + 1);

        return [
            'nextSerial'   => $legacyNext,
            'paddedSerial' => str_pad((string) $legacyNext, 5, '0', STR_PAD_LEFT),
            'rangeStart'   => null,
            'rangeEnd'     => null,
            'exhausted'    => false,
            'remaining'    => null,
            'branchId'     => $branch?->id ? (int) $branch->id : null,
        ];
    }

    /**
     * Atomically allocate the next unique 11-character `student_identity` inside an active DB transaction.
     * Locks the branch row (`lockForUpdate()`) to serialize concurrent branch allocations.
     *
     * @throws ValidationException when a configured branch serial range is exhausted.
     */
    public function allocateNextIdentity(
        int $branchId,
        int $classId,
        ?string $yearTwoDigit = null,
        ?string $monthTwoDigit = null,
        int $collisionOffset = 0
    ): string {
        $branch = Branch::query()
            ->where('id', $branchId)
            ->lockForUpdate()
            ->first();

        $schoolClass = Classes::query()->find($classId);
        $classShort = $this->resolveClassCode((string) ($schoolClass?->class_name ?? 'Class'));

        $yy = ($yearTwoDigit !== null && preg_match('/^\d{2}$/', $yearTwoDigit) === 1)
            ? $yearTwoDigit
            : date('y');
        $mm = ($monthTwoDigit !== null && preg_match('/^\d{2}$/', $monthTwoDigit) === 1)
            ? $monthTwoDigit
            : date('m');

        $prefix = "{$yy}{$mm}{$classShort}";

        // Mode A: Configured multi-branch serial range (race-safe & typo-immune)
        if ($branch !== null && $branch->student_id_start !== null) {
            $start = (int) $branch->student_id_start;
            $end = $branch->student_id_end !== null ? (int) $branch->student_id_end : self::MAX_SERIAL;

            $maxInRange = $this->findMaxSerialInRange($start, $end, true);
            $nextSerial = max($maxInRange, $start - 1) + 1 + max(0, $collisionOffset);

            while (true) {
                if ($nextSerial > $end) {
                    $formattedStart = str_pad((string) $start, 5, '0', STR_PAD_LEFT);
                    $formattedEnd = str_pad((string) $end, 5, '0', STR_PAD_LEFT);
                    throw ValidationException::withMessages([
                        'student_identity' => [
                            "Student ID serial range for {$branch->branch_name} ({$formattedStart}–{$formattedEnd}) is exhausted. Please expand the range in Branch Management.",
                        ],
                    ]);
                }

                $paddedSerial = str_pad((string) $nextSerial, 5, '0', STR_PAD_LEFT);
                $candidate = "{$prefix}{$paddedSerial}";

                $exists = Student::query()
                    ->where('student_identity', $candidate)
                    ->lockForUpdate()
                    ->exists();

                if (!$exists) {
                    return $candidate;
                }

                $nextSerial++;
            }
        }

        // Mode B: Legacy unconfigured-branch fallback (100% backwards-compatible with existing tests)
        $existingPrefixIds = Student::query()
            ->where('student_identity', 'like', $prefix . '%')
            ->orderBy('id', 'asc')
            ->lockForUpdate()
            ->pluck('student_identity');

        $maxPrefixSerial = 0;
        $escapedPrefix = preg_quote($prefix, '/');
        foreach ($existingPrefixIds as $existingId) {
            if (preg_match('/^' . $escapedPrefix . '(\d+)$/', (string) $existingId, $matches) === 1) {
                $serialVal = (int) $matches[1];
                if ($serialVal > $maxPrefixSerial) {
                    $maxPrefixSerial = $serialVal;
                }
            }
        }

        $nextSerial = max(
            self::LEGACY_MINIMUM_SERIAL,
            Student::query()->count() + 1,
            $maxPrefixSerial + 1
        ) + max(0, $collisionOffset);

        do {
            $paddedSerial = str_pad((string) $nextSerial, 5, '0', STR_PAD_LEFT);
            $studentIdentity = "{$prefix}{$paddedSerial}";
            $nextSerial++;
        } while (Student::query()->where('student_identity', $studentIdentity)->lockForUpdate()->exists());

        return $studentIdentity;
    }

    /**
     * Find the highest valid trailing 5-digit serial currently present in `students`
     * strictly within [$rangeStart, $rangeEnd].
     */
    private function findMaxSerialInRange(int $rangeStart, int $rangeEnd, bool $lock): int
    {
        $query = Student::query()->orderBy('id', 'asc');
        if ($lock) {
            $query->lockForUpdate();
        }

        $identities = $query->pluck('student_identity');
        $maxSerial = 0;

        foreach ($identities as $identity) {
            $serial = $this->extractSerialIfInRange((string) $identity, $rangeStart, $rangeEnd);
            if ($serial !== null && $serial > $maxSerial) {
                $maxSerial = $serial;
            }
        }

        return $maxSerial;
    }
}
