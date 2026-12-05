<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\FeeCategory;
use App\Models\FeeInvoice;
use App\Models\FeeSetup;
use App\Models\SessionYear;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class FeeSetupCarryForwardService
{
    public const ADMISSION_CATEGORY_LOWER = 'admission fee';
    public const FINE_CATEGORY_LOWER = 'fine';

    public function __construct(
        protected ?FeeGenerationService $feeGenerationService = null
    ) {
        $this->feeGenerationService = $feeGenerationService ?? app(FeeGenerationService::class);
    }

    /**
     * Return sessions ordered newest-first that hold at least one active scheduled fee setup
     * (excluding legacy Admission Fee & Fine by default) so UI dropdowns display clear counts.
     *
     * @return Collection<int, array{
     *     id: int,
     *     session_name: string,
     *     active_setups_count: int,
     *     admission_setups_count: int,
     *     total_active_count: int,
     *     label: string
     * }>
     */
    public function getCloneableSourceSessions(?int $excludeSessionId = null): Collection
    {
        $sessionsQuery = SessionYear::orderByDesc('id');
        if ($excludeSessionId !== null) {
            $sessionsQuery->where('id', '!=', $excludeSessionId);
        }
        $sessions = $sessionsQuery->get();

        if ($sessions->isEmpty()) {
            return collect();
        }

        $countsRaw = DB::table('fee_setups')
            ->join('fee_categories', 'fee_setups.fee_category_id', '=', 'fee_categories.id')
            ->where('fee_setups.status', 'Active')
            ->whereIn('fee_setups.session_year_id', $sessions->pluck('id')->all())
            ->select(
                'fee_setups.session_year_id',
                DB::raw('LOWER(TRIM(fee_categories.name)) as cat_lower'),
                DB::raw('COUNT(*) as cnt')
            )
            ->groupBy('fee_setups.session_year_id', DB::raw('LOWER(TRIM(fee_categories.name))'))
            ->get();

        $bySession = [];
        foreach ($countsRaw as $row) {
            $sid = (int) $row->session_year_id;
            $catLower = (string) $row->cat_lower;
            $cnt = (int) $row->cnt;

            if (!isset($bySession[$sid])) {
                $bySession[$sid] = ['scheduled' => 0, 'admission' => 0, 'total' => 0];
            }

            if ($catLower === self::FINE_CATEGORY_LOWER) {
                continue;
            }

            $bySession[$sid]['total'] += $cnt;
            if ($catLower === self::ADMISSION_CATEGORY_LOWER) {
                $bySession[$sid]['admission'] += $cnt;
            } else {
                $bySession[$sid]['scheduled'] += $cnt;
            }
        }

        return $sessions
            ->map(function (SessionYear $session) use ($bySession): array {
                $sid = (int) $session->id;
                $scheduled = $bySession[$sid]['scheduled'] ?? 0;
                $admission = $bySession[$sid]['admission'] ?? 0;
                $total = $bySession[$sid]['total'] ?? 0;

                return [
                    'id'                     => $sid,
                    'session_name'           => (string) $session->session_name,
                    'active_setups_count'    => $scheduled,
                    'admission_setups_count' => $admission,
                    'total_active_count'     => $total,
                    'label'                  => "{$session->session_name} ({$scheduled} active fee items)",
                ];
            })
            ->filter(static fn (array $item): bool => $item['active_setups_count'] > 0)
            ->values();
    }

    /**
     * Read-only preview of cloning active fee setups from sourceSession -> targetSession.
     * Performs zero database writes.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function previewClone(int $sourceSessionId, int $targetSessionId, array $options = []): array
    {
        [$sourceSession, $targetSession, $normalized] = $this->validateCloneRequest($sourceSessionId, $targetSessionId, $options);

        $sourceData = $this->loadCloneSourceSetups($sourceSession->id, $normalized);
        $sourceSetups = $sourceData['setups'];
        $excludedAdmissionCount = $sourceData['excluded_admission'];

        $existingTargetSlots = $this->buildTargetSlotLookup($targetSession->id);

        $willCreate = 0;
        $willSkip = 0;
        $categoryStats = [];

        foreach ($sourceSetups as $setup) {
            $slotKey = $this->buildSlotKey(
                (int) $setup->branch_id,
                (int) $setup->class_id,
                (int) $setup->fee_category_id,
                $setup->fee_month
            );

            $catId = (int) $setup->fee_category_id;
            $catName = (string) ($setup->category?->name ?? "Category #{$catId}");
            if (!isset($categoryStats[$catId])) {
                $categoryStats[$catId] = [
                    'fee_category_id' => $catId,
                    'category_name'   => $catName,
                    'total_source'    => 0,
                    'will_create'     => 0,
                    'will_skip'       => 0,
                ];
            }
            $categoryStats[$catId]['total_source']++;

            if (isset($existingTargetSlots[$slotKey])) {
                $willSkip++;
                $categoryStats[$catId]['will_skip']++;
                continue;
            }

            // Validate adjusted amount via BCMath so negative adjustments fail fast during preview too
            $this->computeAdjustedAmount(
                (string) $setup->amount,
                $normalized['adjustment_type'],
                $normalized['adjustment_value']
            );

            $existingTargetSlots[$slotKey] = true;
            $willCreate++;
            $categoryStats[$catId]['will_create']++;
        }

        return [
            'source_session_id'   => (int) $sourceSession->id,
            'source_session_name' => (string) $sourceSession->session_name,
            'target_session_id'   => (int) $targetSession->id,
            'target_session_name' => (string) $targetSession->session_name,
            'total_source'        => $sourceSetups->count(),
            'will_create'         => $willCreate,
            'will_skip_existing'  => $willSkip,
            'excluded_admission'  => $excludedAdmissionCount,
            'include_admission'   => $normalized['include_admission_fee'],
            'adjustment_type'     => $normalized['adjustment_type'],
            'adjustment_value'    => $normalized['adjustment_value'],
            'by_category'         => array_values($categoryStats),
        ];
    }

    /**
     * Atomically and idempotently clone active fee setups from sourceSession -> targetSession.
     * Review-first safety: strictly clones fee_setups only — NEVER auto-generates fee_invoices.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function cloneSessionSetups(
        int $sourceSessionId,
        int $targetSessionId,
        array $options,
        int $actorId
    ): array {
        [$sourceSession, $targetSession, $normalized] = $this->validateCloneRequest($sourceSessionId, $targetSessionId, $options);

        $txResult = DB::transaction(function () use ($sourceSession, $targetSession, $normalized, $actorId): array {
            $sourceData = $this->loadCloneSourceSetups((int) $sourceSession->id, $normalized);
            $sourceSetups = $sourceData['setups'];
            $excludedAdmissionCount = $sourceData['excluded_admission'];

            // Lock existing target session fee setups to prevent concurrent duplicate inserts
            $existingTarget = FeeSetup::where('session_year_id', (int) $targetSession->id)
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            $existingTargetSlots = [];
            foreach ($existingTarget as $tSetup) {
                $slotKey = $this->buildSlotKey(
                    (int) $tSetup->branch_id,
                    (int) $tSetup->class_id,
                    (int) $tSetup->fee_category_id,
                    $tSetup->fee_month
                );
                $existingTargetSlots[$slotKey] = true;
            }

            $createdCount = 0;
            $skippedCount = 0;
            $categoryStats = [];

            foreach ($sourceSetups as $setup) {
                $normalizedMonth = $this->normalizeFeeMonth($setup->fee_month);
                $slotKey = $this->buildSlotKey(
                    (int) $setup->branch_id,
                    (int) $setup->class_id,
                    (int) $setup->fee_category_id,
                    $normalizedMonth
                );

                $catId = (int) $setup->fee_category_id;
                $catName = (string) ($setup->category?->name ?? "Category #{$catId}");
                if (!isset($categoryStats[$catId])) {
                    $categoryStats[$catId] = [
                        'fee_category_id' => $catId,
                        'category_name'   => $catName,
                        'created'         => 0,
                        'skipped'         => 0,
                    ];
                }

                if (isset($existingTargetSlots[$slotKey])) {
                    $skippedCount++;
                    $categoryStats[$catId]['skipped']++;
                    continue;
                }

                $adjustedAmount = $this->computeAdjustedAmount(
                    (string) $setup->amount,
                    $normalized['adjustment_type'],
                    $normalized['adjustment_value']
                );

                FeeSetup::create([
                    'branch_id'       => (int) $setup->branch_id,
                    'class_id'        => (int) $setup->class_id,
                    'session_year_id' => (int) $targetSession->id,
                    'fee_category_id' => $catId,
                    'amount'          => $adjustedAmount,
                    'fee_month'       => $normalizedMonth,
                    'status'          => 'Active',
                    'user_id'         => $actorId,
                ]);

                $existingTargetSlots[$slotKey] = true;
                $createdCount++;
                $categoryStats[$catId]['created']++;
            }

            return [
                'total_source'       => $sourceSetups->count(),
                'created_count'      => $createdCount,
                'skipped_count'      => $skippedCount,
                'excluded_admission' => $excludedAdmissionCount,
                'by_category'        => array_values($categoryStats),
            ];
        });

        // Read-only status refresh (strictly NO automatic invoice generation)
        $statusSnapshot = $this->feeGenerationService->getSessionGenerationStatus((int) $targetSession->id);

        $summary = [
            'source_session_id'   => (int) $sourceSession->id,
            'source_session_name' => (string) $sourceSession->session_name,
            'target_session_id'   => (int) $targetSession->id,
            'target_session_name' => (string) $targetSession->session_name,
            'total_source'        => $txResult['total_source'],
            'created_count'       => $txResult['created_count'],
            'skipped_count'       => $txResult['skipped_count'],
            'excluded_admission'  => $txResult['excluded_admission'],
            'include_admission'   => $normalized['include_admission_fee'],
            'adjustment_type'     => $normalized['adjustment_type'],
            'adjustment_value'    => $normalized['adjustment_value'],
            'by_category'         => $txResult['by_category'],
            'status_snapshot'     => $statusSnapshot,
        ];

        Log::info('Fee setups carried forward', [
            'actor_id'           => $actorId,
            'source_session_id'  => $summary['source_session_id'],
            'target_session_id'  => $summary['target_session_id'],
            'created_count'      => $summary['created_count'],
            'skipped_count'      => $summary['skipped_count'],
            'excluded_admission' => $summary['excluded_admission'],
            'adjustment_type'    => $summary['adjustment_type'],
            'adjustment_value'   => $summary['adjustment_value'],
        ]);

        app(ActivityLogger::class)->logAction(
            'action.fee_setups_cloned',
            'Fees',
            "Cloned {$summary['created_count']} fee setup(s) from {$summary['source_session_name']} to {$summary['target_session_name']} ({$summary['skipped_count']} skipped)",
            $targetSession,
            null,
            [
                'source_session_id'   => $summary['source_session_id'],
                'source_session_name' => $summary['source_session_name'],
                'target_session_id'   => $summary['target_session_id'],
                'target_session_name' => $summary['target_session_name'],
                'created_count'       => $summary['created_count'],
                'skipped_count'       => $summary['skipped_count'],
                'excluded_admission'  => $summary['excluded_admission'],
                'adjustment_type'     => $summary['adjustment_type'],
                'adjustment_value'    => $summary['adjustment_value'],
            ],
            ['fee_setups']
        );

        return $summary;
    }

    /**
     * Load the 12-class (Play -> Ten) matrix data for a specific (branch, session, category, month) scope,
     * including existing fee amounts and invoice-lock metadata per class.
     *
     * @return array<string, mixed>
     */
    public function getMatrixData(
        int $branchId,
        int $sessionYearId,
        int $feeCategoryId,
        ?string $feeMonth
    ): array {
        $branch = Branch::findOrFail($branchId);
        $session = SessionYear::findOrFail($sessionYearId);
        $category = FeeCategory::findOrFail($feeCategoryId);
        $normalizedMonth = $this->normalizeFeeMonth($feeMonth);

        // Strictly ordered Play -> Ten via Classes global scope
        $classes = Classes::all();

        $existingSetups = $this->queryMatchingScopeSetups($branchId, $sessionYearId, $feeCategoryId, $normalizedMonth)
            ->orderBy('id', 'asc')
            ->get()
            ->keyBy('class_id');

        $setupIds = $existingSetups->pluck('id')->all();
        $invoiceCounts = [];
        if (!empty($setupIds)) {
            $invoiceCounts = FeeInvoice::whereIn('fee_setup_id', $setupIds)
                ->select('fee_setup_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('fee_setup_id')
                ->pluck('cnt', 'fee_setup_id')
                ->map(static fn ($c): int => (int) $c)
                ->all();
        }

        $rows = [];
        $lockedCount = 0;
        $configuredCount = 0;

        foreach ($classes as $cls) {
            /** @var FeeSetup|null $setup */
            $setup = $existingSetups->get($cls->id);
            $invCount = $setup ? ($invoiceCounts[$setup->id] ?? 0) : 0;
            $isLocked = $invCount > 0;
            if ($setup) {
                $configuredCount++;
            }
            if ($isLocked) {
                $lockedCount++;
            }

            $rows[] = [
                'class_id'       => (int) $cls->id,
                'class_name'     => (string) $cls->class_name,
                'setup_id'       => $setup ? (int) $setup->id : null,
                'amount'         => $setup ? $this->toDecimal((string) $setup->amount) : '',
                'invoices_count' => $invCount,
                'has_invoices'   => $isLocked,
                'is_locked'      => $isLocked,
            ];
        }

        return [
            'branch_id'        => (int) $branch->id,
            'branch_name'      => (string) $branch->branch_name,
            'session_year_id'  => (int) $session->id,
            'session_name'     => (string) $session->session_name,
            'fee_category_id'  => (int) $category->id,
            'category_name'    => (string) $category->name,
            'fee_month'        => $normalizedMonth,
            'configured_count' => $configuredCount,
            'locked_count'     => $lockedCount,
            'rows'             => $rows,
        ];
    }

    /**
     * Atomically create or update fee setups across multiple classes (Play -> Ten) for one scope.
     * Protects any class row whose setup already has generated invoices (reports them in `locked_rows`).
     * Review-first safety: strictly updates fee_setups only — NEVER auto-generates fee_invoices.
     *
     * @param  array<int|string, mixed>  $classAmounts  Map of [class_id => amount|''|null]
     * @return array<string, mixed>
     */
    public function bulkUpsertMatrix(
        int $branchId,
        int $sessionYearId,
        int $feeCategoryId,
        ?string $feeMonth,
        array $classAmounts,
        int $actorId
    ): array {
        $branch = Branch::findOrFail($branchId);
        $session = SessionYear::findOrFail($sessionYearId);
        $category = FeeCategory::findOrFail($feeCategoryId);
        $normalizedMonth = $this->normalizeFeeMonth($feeMonth);

        $validClasses = Classes::all()->keyBy('id');

        // Pre-validate every non-blank monetary amount before opening transaction
        $normalizedInputs = [];
        foreach ($classAmounts as $rawClassId => $rawAmount) {
            if (!is_numeric($rawClassId)) {
                continue;
            }
            $cid = (int) $rawClassId;
            if (!$validClasses->has($cid)) {
                throw ValidationException::withMessages([
                    "amounts.{$cid}" => ["Invalid class ID {$cid}."],
                ]);
            }

            if ($rawAmount === null || trim((string) $rawAmount) === '') {
                $normalizedInputs[$cid] = null;
                continue;
            }

            $decimal = $this->toDecimal((string) $rawAmount, "amounts.{$cid}");
            if (bccomp($decimal, '0.00', 2) < 0) {
                $clsName = $validClasses[$cid]->class_name;
                throw ValidationException::withMessages([
                    "amounts.{$cid}" => ["Fee amount for Class {$clsName} cannot be negative."],
                ]);
            }

            $normalizedInputs[$cid] = $decimal;
        }

        $txResult = DB::transaction(function () use (
            $branchId,
            $sessionYearId,
            $feeCategoryId,
            $normalizedMonth,
            $normalizedInputs,
            $validClasses,
            $actorId
        ): array {
            $existingSetups = $this->queryMatchingScopeSetups($branchId, $sessionYearId, $feeCategoryId, $normalizedMonth)
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get()
                ->keyBy('class_id');

            $existingIds = $existingSetups->pluck('id')->all();
            $invoiceCounts = [];
            if (!empty($existingIds)) {
                $invoiceCounts = FeeInvoice::whereIn('fee_setup_id', $existingIds)
                    ->select('fee_setup_id', DB::raw('COUNT(*) as cnt'))
                    ->groupBy('fee_setup_id')
                    ->pluck('cnt', 'fee_setup_id')
                    ->map(static fn ($c): int => (int) $c)
                    ->all();
            }

            $createdCount = 0;
            $updatedCount = 0;
            $unchangedCount = 0;
            $skippedBlankCount = 0;
            $lockedRows = [];

            // Iterate deterministically in academic order (Play -> Ten)
            foreach ($validClasses as $cid => $cls) {
                if (!array_key_exists($cid, $normalizedInputs)) {
                    continue;
                }

                $newAmt = $normalizedInputs[$cid];
                if ($newAmt === null) {
                    $skippedBlankCount++;
                    continue;
                }

                /** @var FeeSetup|null $existing */
                $existing = $existingSetups->get($cid);

                if ($existing) {
                    $currentAmt = $this->toDecimal((string) $existing->amount);
                    if (bccomp($currentAmt, $newAmt, 2) === 0) {
                        $unchangedCount++;
                        continue;
                    }

                    $invCount = $invoiceCounts[$existing->id] ?? 0;
                    if ($invCount > 0) {
                        $lockedRows[] = [
                            'class_id'         => (int) $cid,
                            'class_name'       => (string) $cls->class_name,
                            'setup_id'         => (int) $existing->id,
                            'invoices_count'   => $invCount,
                            'existing_amount'  => $currentAmt,
                            'attempted_amount' => $newAmt,
                        ];
                        continue;
                    }

                    $existing->amount = $newAmt;
                    $existing->status = 'Active';
                    $existing->save();
                    $updatedCount++;
                } else {
                    FeeSetup::create([
                        'branch_id'       => $branchId,
                        'class_id'        => (int) $cid,
                        'session_year_id' => $sessionYearId,
                        'fee_category_id' => $feeCategoryId,
                        'amount'          => $newAmt,
                        'fee_month'       => $normalizedMonth,
                        'status'          => 'Active',
                        'user_id'         => $actorId,
                    ]);
                    $createdCount++;
                }
            }

            return [
                'created_count'       => $createdCount,
                'updated_count'       => $updatedCount,
                'unchanged_count'     => $unchangedCount,
                'skipped_blank_count' => $skippedBlankCount,
                'locked_count'        => count($lockedRows),
                'locked_rows'         => $lockedRows,
            ];
        });

        $statusSnapshot = $this->feeGenerationService->getSessionGenerationStatus($sessionYearId);

        Log::info('Fee setup bulk matrix saved', [
            'actor_id'        => $actorId,
            'branch_id'       => $branch->id,
            'session_year_id' => $session->id,
            'fee_category_id' => $category->id,
            'fee_month'       => $normalizedMonth,
            'created_count'   => $txResult['created_count'],
            'updated_count'   => $txResult['updated_count'],
            'locked_count'    => $txResult['locked_count'],
        ]);

        app(ActivityLogger::class)->logAction(
            'action.fee_setup_bulk_matrix',
            'Fees',
            "Saved bulk class fee matrix for {$category->name} ({$session->session_name}): {$txResult['created_count']} created, {$txResult['updated_count']} updated, {$txResult['locked_count']} locked",
            $session,
            null,
            [
                'branch_id'       => (int) $branch->id,
                'branch_name'     => (string) $branch->branch_name,
                'session_year_id' => (int) $session->id,
                'session_name'    => (string) $session->session_name,
                'fee_category_id' => (int) $category->id,
                'category_name'   => (string) $category->name,
                'fee_month'       => $normalizedMonth,
                'created_count'   => $txResult['created_count'],
                'updated_count'   => $txResult['updated_count'],
                'locked_count'    => $txResult['locked_count'],
            ],
            ['fee_setups']
        );

        return array_merge($txResult, [
            'branch_id'       => (int) $branch->id,
            'session_year_id' => (int) $session->id,
            'session_name'    => (string) $session->session_name,
            'fee_category_id' => (int) $category->id,
            'category_name'   => (string) $category->name,
            'fee_month'       => $normalizedMonth,
            'status_snapshot' => $statusSnapshot,
        ]);
    }

    /**
     * Pure BCMath amount adjustment supporting 'none', 'flat', and 'percent' modes with
     * deterministic half-up rounding to 2 decimal places and strict non-negative validation.
     */
    public function computeAdjustedAmount(
        string $baseAmount,
        string $adjustmentType = 'none',
        string $adjustmentValue = '0.00'
    ): string {
        $base = $this->toDecimal($baseAmount, 'amount');
        $type = strtolower(trim($adjustmentType));

        if ($type === '' || $type === 'none') {
            return $base;
        }

        $valNormalized = $this->normalizeSignedDecimal($adjustmentValue, 'adjustment_value');

        if ($type === 'flat') {
            $result = bcadd($base, $valNormalized, 2);
        } elseif ($type === 'percent') {
            $deltaRaw = bcdiv(bcmul($base, $valNormalized, 6), '100', 6);
            $deltaRounded = $this->roundHalfUp($deltaRaw, 2);
            $result = bcadd($base, $deltaRounded, 2);
        } else {
            throw ValidationException::withMessages([
                'adjustment_type' => ["Invalid adjustment type '{$adjustmentType}'. Allowed: none, flat, percent."],
            ]);
        }

        if (bccomp($result, '0.00', 2) < 0) {
            throw ValidationException::withMessages([
                'adjustment_value' => [
                    "Fee adjustment ({$type}: {$valNormalized}) would produce a negative amount (৳{$result}) from base fee ৳{$base}.",
                ],
            ]);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{0: SessionYear, 1: SessionYear, 2: array<string, mixed>}
     */
    private function validateCloneRequest(int $sourceSessionId, int $targetSessionId, array $options): array
    {
        if ($sourceSessionId === $targetSessionId) {
            throw ValidationException::withMessages([
                'source_session_id' => ['Source session and target session must be different.'],
            ]);
        }

        $sourceSession = SessionYear::find($sourceSessionId);
        if (!$sourceSession) {
            throw ValidationException::withMessages([
                'source_session_id' => ['Selected source session was not found.'],
            ]);
        }

        $targetSession = SessionYear::find($targetSessionId);
        if (!$targetSession) {
            throw ValidationException::withMessages([
                'target_session_id' => ['Selected target session was not found.'],
            ]);
        }

        $adjType = strtolower(trim((string) ($options['adjustment_type'] ?? 'none')));
        if (!in_array($adjType, ['none', 'flat', 'percent'], true)) {
            throw ValidationException::withMessages([
                'adjustment_type' => ['Adjustment type must be none, flat, or percent.'],
            ]);
        }

        $rawAdjVal = $options['adjustment_value'] ?? '0';
        $adjValue = ($adjType === 'none' || $rawAdjVal === null || trim((string) $rawAdjVal) === '')
            ? '0.00'
            : $this->normalizeSignedDecimal((string) $rawAdjVal, 'adjustment_value');

        $categoryIds = [];
        if (!empty($options['category_ids']) && is_array($options['category_ids'])) {
            foreach ($options['category_ids'] as $cid) {
                if (is_numeric($cid) && (int) $cid > 0) {
                    $categoryIds[] = (int) $cid;
                }
            }
            $categoryIds = array_values(array_unique($categoryIds));
        }

        $branchId = !empty($options['branch_id']) && is_numeric($options['branch_id'])
            ? (int) $options['branch_id']
            : null;

        $normalized = [
            'branch_id'             => $branchId,
            'category_ids'          => $categoryIds,
            'include_admission_fee' => (bool) ($options['include_admission_fee'] ?? false),
            'adjustment_type'       => $adjType,
            'adjustment_value'      => $adjValue,
        ];

        return [$sourceSession, $targetSession, $normalized];
    }

    /**
     * @param  array<string, mixed>  $normalized
     * @return array{setups: Collection<int, FeeSetup>, excluded_admission: int}
     */
    private function loadCloneSourceSetups(int $sourceSessionId, array $normalized): array
    {
        $baseQuery = FeeSetup::with(['category', 'schoolClass', 'branch'])
            ->where('session_year_id', $sourceSessionId)
            ->where('status', 'Active')
            ->whereHas('category', function ($cq): void {
                $cq->whereRaw('LOWER(TRIM(name)) != ?', [self::FINE_CATEGORY_LOWER]);
            });

        if (!empty($normalized['branch_id'])) {
            $baseQuery->where('branch_id', (int) $normalized['branch_id']);
        }

        $allCandidates = $baseQuery->orderBy('id', 'asc')->get();

        $excludedAdmission = 0;
        $filtered = $allCandidates->filter(function (FeeSetup $setup) use ($normalized, &$excludedAdmission): bool {
            $catLower = strtolower(trim((string) ($setup->category?->name ?? '')));
            if ($catLower === self::ADMISSION_CATEGORY_LOWER && !$normalized['include_admission_fee']) {
                $excludedAdmission++;

                return false;
            }

            if (!empty($normalized['category_ids']) && !in_array((int) $setup->fee_category_id, $normalized['category_ids'], true)) {
                return false;
            }

            return true;
        })->values();

        return [
            'setups'             => $filtered,
            'excluded_admission' => $excludedAdmission,
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function buildTargetSlotLookup(int $targetSessionId): array
    {
        $lookup = [];
        $existing = FeeSetup::where('session_year_id', $targetSessionId)
            ->get(['branch_id', 'class_id', 'fee_category_id', 'fee_month']);

        foreach ($existing as $setup) {
            $key = $this->buildSlotKey(
                (int) $setup->branch_id,
                (int) $setup->class_id,
                (int) $setup->fee_category_id,
                $setup->fee_month
            );
            $lookup[$key] = true;
        }

        return $lookup;
    }

    private function queryMatchingScopeSetups(
        int $branchId,
        int $sessionYearId,
        int $feeCategoryId,
        ?string $normalizedMonth
    ) {
        $q = FeeSetup::where('branch_id', $branchId)
            ->where('session_year_id', $sessionYearId)
            ->where('fee_category_id', $feeCategoryId);

        if ($normalizedMonth === null) {
            $q->where(function ($mq): void {
                $mq->whereNull('fee_month')->orWhere('fee_month', '');
            });
        } else {
            $q->whereRaw('LOWER(TRIM(fee_month)) = ?', [strtolower($normalizedMonth)]);
        }

        return $q;
    }

    public function buildSlotKey(int $branchId, int $classId, int $feeCategoryId, ?string $feeMonth): string
    {
        $normMonth = $this->normalizeFeeMonth($feeMonth);
        $monthPart = $normMonth === null ? '__NULL__' : strtolower($normMonth);

        return "{$branchId}|{$classId}|{$feeCategoryId}|{$monthPart}";
    }

    public function normalizeFeeMonth(?string $feeMonth): ?string
    {
        $trimmed = trim((string) ($feeMonth ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    private function toDecimal(string $value, string $field = 'amount'): string
    {
        $clean = trim($value);
        if (!preg_match('/^-?\d+(\.\d+)?$/', $clean)) {
            throw ValidationException::withMessages([
                $field => ["Invalid numeric amount '{$value}'."],
            ]);
        }

        return $this->roundHalfUp($clean, 2);
    }

    private function normalizeSignedDecimal(string $value, string $field = 'adjustment_value'): string
    {
        $clean = trim($value);
        if (!preg_match('/^[+-]?\d+(\.\d+)?$/', $clean)) {
            throw ValidationException::withMessages([
                $field => ["Invalid adjustment value '{$value}'."],
            ]);
        }
        $clean = ltrim($clean, '+');

        return $this->roundHalfUp($clean, 4);
    }

    private function roundHalfUp(string $number, int $precision = 2): string
    {
        $clean = trim($number);
        $isNegative = str_starts_with($clean, '-');
        $abs = $isNegative ? substr($clean, 1) : $clean;
        $half = '0.' . str_repeat('0', $precision) . '5';
        $roundedAbs = bcadd($abs, $half, $precision);

        if (bccomp($roundedAbs, '0.' . str_repeat('0', $precision), $precision) === 0) {
            return bcadd('0', '0', $precision);
        }

        return $isNegative ? '-' . $roundedAbs : $roundedAbs;
    }
}
