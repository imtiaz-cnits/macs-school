<?php

namespace App\Http\Controllers;

use App\Models\AdmissionFeeStructure;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\FeeCategory;
use App\Models\FeeSetup;
use App\Models\SessionYear;
use App\Models\User;
use App\Services\AdmissionCollectionService;
use App\Services\AdmissionDiscountEngine;
use App\Services\AdmissionFeeStructureService;
use App\Services\PromotedSessionInvoiceService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Operational UI & API Controller for Versioned Admission Fee Structures,
 * Read-Only Admission Package Preview, and Admin-Only BCMath Discount Preview (Subphase 4E).
 */
class AdmissionFeeStructureController extends Controller
{
    public const PENDING_SCHEMA_WARNING = 'Admission schema migrations are pending. Please contact the system administrator.';

    public function __construct(
        protected AdmissionFeeStructureService $structureService
    ) {
    }

    /**
     * Enforce RBAC authorization for Admission Fee Structure management.
     */
    protected function authorizeStructureAdmin(): User
    {
        $user = Auth::user();
        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        if (!method_exists($user, 'hasAccess') || !$user->hasAccess('fees.admission_structures.manage')) {
            abort(403, 'Unauthorized access to Admission Fee Structures.');
        }

        return $user;
    }

    /**
     * Strictly enforce Super Admin and Admin authority for Promoted / Session Fee
     * invoice preview and bulk generation (even if another role holds manage access).
     */
    public static function userCanGeneratePromotedInvoices(?User $user): bool
    {
        if (!$user || !empty($user->suspended_at)) {
            return false;
        }

        $allowedSlugs = ['super-admin', 'admin'];
        $allowedNames = ['super admin', 'admin'];

        if (method_exists($user, 'tyroRoleSlugs')) {
            $slugs = array_map(
                static fn ($slug): string => mb_strtolower(trim((string) $slug)),
                (array) $user->tyroRoleSlugs()
            );
            if (count(array_intersect($allowedSlugs, $slugs)) > 0) {
                return true;
            }
        }

        return $user->roles()
            ->get(['name', 'slug'])
            ->contains(function ($role) use ($allowedSlugs, $allowedNames): bool {
                $slug = mb_strtolower(trim((string) ($role->slug ?? '')));
                $name = mb_strtolower(trim((string) ($role->name ?? '')));

                return in_array($slug, $allowedSlugs, true) || in_array($name, $allowedNames, true);
            });
    }

    protected function authorizePromotedInvoiceAdmin(): User
    {
        $user = $this->authorizeStructureAdmin();
        if (!self::userCanGeneratePromotedInvoices($user)) {
            abort(403, 'Only Super Admin and Admin users may preview or generate Promoted / Session Fee invoices.');
        }

        return $user;
    }

    /**
     * Enforce RBAC authorization for Admission Discount preview calculations.
     */
    protected function authorizeDiscountPreview(): User
    {
        $user = Auth::user();
        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        if (
            !method_exists($user, 'hasAnyAccess')
            || !$user->hasAnyAccess(['fees.admission_structures.manage', 'fees.discount.grant'])
        ) {
            abort(403, 'Unauthorized access to Admission Discount preview.');
        }

        return $user;
    }

    /**
     * Authorize read-only active package lookup during student admission or fee invoice generation.
     */
    protected function authorizeReadScope(): User
    {
        $user = Auth::user();
        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        if (
            !method_exists($user, 'hasAnyAccess')
            || !$user->hasAnyAccess(['students.create', 'fees.admission_structures.manage', 'fees.invoices.generate'])
        ) {
            abort(403, 'Unauthorized access.');
        }

        return $user;
    }

    /**
     * Metadata-only schema readiness check (executes zero data queries against pending tables).
     */
    protected function admissionSchemaReady(): bool
    {
        return Schema::hasTable('admission_fee_structures')
            && Schema::hasTable('admission_fee_structure_items')
            && Schema::hasTable('admission_invoice_head_allocations')
            && Schema::hasTable('admission_payment_head_allocations')
            && Schema::hasColumn('fee_invoices', 'admission_fee_structure_id')
            && Schema::hasColumn('fee_payments', 'status');
    }

    protected function pendingSchemaJsonResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'tables_available' => false,
            'message' => self::PENDING_SCHEMA_WARNING,
        ], 422);
    }

    /**
     * Display Admission Fee Structures Console or JSON listing.
     */
    public function index(Request $request): JsonResponse|View
    {
        $this->authorizeStructureAdmin();

        $schemaReady = $this->admissionSchemaReady();
        $filters = $request->validate([
            'branch_id' => 'nullable|exists:branches,id',
            'class_id' => 'nullable|exists:classes,id',
            'session_year_id' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '' || $value === 'all_time') {
                        return;
                    }
                    if (!ctype_digit((string) $value) || !SessionYear::whereKey((int) $value)->exists()) {
                        $fail('Selected session year filter is invalid.');
                    }
                },
            ],
            'tab' => 'nullable|in:all,new_admission,promoted,archived',
            'structure_type' => 'nullable|in:new_admission,promoted',
            'status' => 'nullable|in:Active,Inactive,Archived',
            'search' => 'nullable|string|max:120',
        ]);

        $rawTab = strtolower(trim((string) ($filters['tab'] ?? '')));
        $rawType = trim((string) ($filters['structure_type'] ?? ''));
        $rawStatus = trim((string) ($filters['status'] ?? ''));

        if ($rawTab === 'archived') {
            $filters['tab'] = 'archived';
            $filters['structure_type'] = '';
            $filters['status'] = 'Archived';
        } elseif ($rawTab === '' && $rawStatus === 'Archived') {
            // Backward compatibility for legacy ?status=Archived requests without tab param.
            $filters['tab'] = 'archived';
            $filters['structure_type'] = '';
            $filters['status'] = 'Archived';
        } else {
            if ($rawTab === '') {
                $filters['tab'] = in_array($rawType, ['new_admission', 'promoted'], true)
                    ? $rawType
                    : 'all';
            } else {
                $filters['tab'] = $rawTab;
                if (in_array($rawTab, ['new_admission', 'promoted'], true)) {
                    $filters['structure_type'] = $rawTab;
                } elseif ($rawTab === 'all') {
                    $filters['structure_type'] = '';
                }
            }
            if ($rawStatus === 'Archived') {
                // Prevent stale Archived status from contradicting non-archived tabs.
                $filters['status'] = '';
            }
        }

        if (!$schemaReady) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'tables_available' => false,
                    'schema_warning' => self::PENDING_SCHEMA_WARNING,
                    'structures' => [],
                ]);
            }

            $options = $this->loadDropdownOptions();

            return view('pages.fees.admission_structures_index', [
                'schemaReady' => false,
                'schemaWarning' => self::PENDING_SCHEMA_WARNING,
                'structuresPayload' => [],
                'filters' => $filters,
                'branches' => $options['branches'],
                'classes' => $options['classes'],
                'sessions' => $options['sessions'],
                'feeCategories' => $options['feeCategories'],
                'canGeneratePromotedInvoices' => self::userCanGeneratePromotedInvoices(Auth::user()),
            ]);
        }

        $structures = $this->structureService->listStructures($filters);
        $structuresPayload = $structures->map(fn (AdmissionFeeStructure $s): array => $this->formatStructureDto($s))->values()->all();

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'tables_available' => true,
                'schema_warning' => null,
                'structures' => $structuresPayload,
            ]);
        }

        $options = $this->loadDropdownOptions();

        return view('pages.fees.admission_structures_index', [
            'schemaReady' => true,
            'schemaWarning' => null,
            'structuresPayload' => $structuresPayload,
            'filters' => $filters,
            'branches' => $options['branches'],
            'classes' => $options['classes'],
            'sessions' => $options['sessions'],
            'feeCategories' => $options['feeCategories'],
            'canGeneratePromotedInvoices' => self::userCanGeneratePromotedInvoices(Auth::user()),
        ]);
    }

    /**
     * Create a new Admission Fee Structure (version 1 or next sequential version in scope).
     */
    public function store(Request $request): JsonResponse
    {
        $actor = $this->authorizeStructureAdmin();
        if (!$this->admissionSchemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        try {
            $payload = $this->extractValidatedPayload($request);
            $created = $this->structureService->createStructure($payload, (int) $actor->id);
            $hydrated = $this->structureService->findStructure((int) $created->id);

            return response()->json([
                'success' => true,
                'message' => "Admission Fee Structure '{$hydrated->structure_name}' (v{$hydrated->version}) created successfully.",
                'structure' => $this->formatStructureDto($hydrated),
            ], 201);
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        }
    }

    /**
     * Create a new immutable version (vN+1) from an existing Admission Fee Structure.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $actor = $this->authorizeStructureAdmin();
        if (!$this->admissionSchemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        try {
            $payload = $this->extractValidatedPayload($request);
            $versioned = $this->structureService->updateStructureWithVersioning($id, $payload, (int) $actor->id);
            $hydrated = $this->structureService->findStructure((int) $versioned->id);

            return response()->json([
                'success' => true,
                'message' => "Created version v{$hydrated->version} for '{$hydrated->structure_name}'. Previous versions remain immutable.",
                'structure' => $this->formatStructureDto($hydrated),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Admission Fee Structure not found.'], 404);
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        }
    }

    /**
     * Activate a specific Admission Fee Structure version.
     */
    public function activate(Request $request, int $id): JsonResponse
    {
        $actor = $this->authorizeStructureAdmin();
        if (!$this->admissionSchemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        try {
            $deactivateExisting = $request->boolean('deactivate_existing', true);
            $activated = $this->structureService->activateStructure($id, (int) $actor->id, $deactivateExisting);
            $hydrated = $this->structureService->findStructure((int) $activated->id);

            return response()->json([
                'success' => true,
                'message' => "Structure '{$hydrated->structure_name}' (v{$hydrated->version}) is now Active.",
                'structure' => $this->formatStructureDto($hydrated),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Admission Fee Structure not found.'], 404);
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        }
    }

    /**
     * Deactivate or archive an Admission Fee Structure version.
     */
    public function deactivate(Request $request, int $id): JsonResponse
    {
        $actor = $this->authorizeStructureAdmin();
        if (!$this->admissionSchemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        try {
            $archive = $request->boolean('archive', false);
            $updated = $this->structureService->deactivateStructure($id, (int) $actor->id, $archive);
            $hydrated = $this->structureService->findStructure((int) $updated->id);

            return response()->json([
                'success' => true,
                'message' => "Structure '{$hydrated->structure_name}' (v{$hydrated->version}) marked {$hydrated->status}.",
                'structure' => $this->formatStructureDto($hydrated),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Admission Fee Structure not found.'], 404);
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        }
    }

    /**
     * Clone a New Admission structure into a Promoted / Session Fee structure excluding Admission Fee.
     */
    public function clonePromoted(Request $request, int $id): JsonResponse
    {
        $actor = $this->authorizeStructureAdmin();
        if (!$this->admissionSchemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        $options = $request->validate([
            'structure_name' => 'nullable|string|max:150',
            'status' => 'nullable|in:Active,Inactive',
            'replace_active' => 'nullable|boolean',
            'notes' => 'nullable|string|max:1000',
            'discountable_item_ids_present' => 'nullable|boolean',
            'discountable_item_ids' => 'nullable|array',
            'discountable_item_ids.*' => 'integer',
        ]);

        // Distinguish omitted key (null -> default Session Fee) vs explicit empty array ([] -> none discountable)
        $discountableItemIds = ($request->has('discountable_item_ids') || $request->boolean('discountable_item_ids_present'))
            ? array_values(array_map('intval', (array) ($options['discountable_item_ids'] ?? [])))
            : null;

        try {
            $cloned = $this->structureService->cloneToPromoted($id, (int) $actor->id, $options, $discountableItemIds);
            $hydrated = $this->structureService->findStructure((int) $cloned->id);

            return response()->json([
                'success' => true,
                'message' => "Cloned Promoted / Session Fee structure '{$hydrated->structure_name}' (v{$hydrated->version}) successfully (Admission Fee excluded).",
                'structure' => $this->formatStructureDto($hydrated),
            ], 201);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Source Admission Fee Structure not found.'], 404);
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        }
    }

    /**
     * Dry-run preview for generating Promoted / Session Fee invoices across all active
     * promoted packages matching optional session / branch / class filters (Option 2B).
     */
    public function previewAllPromotedInvoices(
        Request $request,
        PromotedSessionInvoiceService $promotedInvoiceService
    ): JsonResponse {
        $this->authorizePromotedInvoiceAdmin();
        if (!$this->admissionSchemaReady() || !$promotedInvoiceService->schemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        try {
            $validated = $request->validate([
                'session_year_id' => 'nullable|integer|exists:session_years,id',
                'branch_id' => 'nullable|integer|exists:branches,id',
                'class_id' => 'nullable|integer|exists:classes,id',
            ]);

            $session = $this->resolvePromotedTargetSession($validated['session_year_id'] ?? null);
            $branchId = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
            $classId = !empty($validated['class_id']) ? (int) $validated['class_id'] : null;

            $preview = $promotedInvoiceService->preview($session, $branchId, $classId);

            return response()->json(array_merge([
                'success' => true,
                'mode' => 'all',
            ], $preview));
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        }
    }

    /**
     * Synchronously generate all pending Promoted / Session Fee invoices (Options 2B, 3A).
     */
    public function generateAllPromotedInvoices(
        Request $request,
        PromotedSessionInvoiceService $promotedInvoiceService
    ): JsonResponse {
        $actor = $this->authorizePromotedInvoiceAdmin();
        if (!$this->admissionSchemaReady() || !$promotedInvoiceService->schemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        try {
            $validated = $request->validate([
                'session_year_id' => 'nullable|integer|exists:session_years,id',
                'branch_id' => 'nullable|integer|exists:branches,id',
                'class_id' => 'nullable|integer|exists:classes,id',
            ]);

            $session = $this->resolvePromotedTargetSession($validated['session_year_id'] ?? null);
            $branchId = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
            $classId = !empty($validated['class_id']) ? (int) $validated['class_id'] : null;

            $result = $promotedInvoiceService->generate($session, (int) $actor->id, $branchId, $classId);
            $committed = (int) ($result['committed'] ?? 0);
            $failed = (int) ($result['failed'] ?? 0);

            return response()->json(array_merge([
                'success' => $failed === 0,
                'mode' => 'all',
                'message' => $failed > 0
                    ? "Generated {$committed} Promoted / Session Fee invoice(s) for Session {$session->session_name}; {$failed} failed."
                    : "Generated {$committed} Promoted / Session Fee invoice(s) for Session {$session->session_name}.",
            ], $result));
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        }
    }

    /**
     * Dry-run preview for generating Promoted / Session Fee invoices for one structure row (Option 1B).
     */
    public function previewPromotedInvoices(
        Request $request,
        int $id,
        PromotedSessionInvoiceService $promotedInvoiceService
    ): JsonResponse {
        $this->authorizePromotedInvoiceAdmin();
        if (!$this->admissionSchemaReady() || !$promotedInvoiceService->schemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        try {
            $validated = $request->validate([
                'session_year_id' => 'nullable|integer|exists:session_years,id',
            ]);

            $structure = AdmissionFeeStructure::findOrFail($id);
            $requestedSessionId = $validated['session_year_id'] ?? ($structure->session_year_id ? (int) $structure->session_year_id : null);
            $session = $this->resolvePromotedTargetSession($requestedSessionId);

            $preview = $promotedInvoiceService->preview($session, null, null, (int) $structure->id);

            return response()->json(array_merge([
                'success' => true,
                'mode' => 'single',
            ], $preview));
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Promoted / Session Fee structure not found.'], 404);
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        }
    }

    /**
     * Synchronously generate Promoted / Session Fee invoices for one active structure row (Options 1B, 3A).
     */
    public function generatePromotedInvoices(
        Request $request,
        int $id,
        PromotedSessionInvoiceService $promotedInvoiceService
    ): JsonResponse {
        $actor = $this->authorizePromotedInvoiceAdmin();
        if (!$this->admissionSchemaReady() || !$promotedInvoiceService->schemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        try {
            $validated = $request->validate([
                'session_year_id' => 'nullable|integer|exists:session_years,id',
            ]);

            $structure = AdmissionFeeStructure::findOrFail($id);
            $requestedSessionId = $validated['session_year_id'] ?? ($structure->session_year_id ? (int) $structure->session_year_id : null);
            $session = $this->resolvePromotedTargetSession($requestedSessionId);

            $result = $promotedInvoiceService->generate($session, (int) $actor->id, null, null, (int) $structure->id);
            $committed = (int) ($result['committed'] ?? 0);
            $failed = (int) ($result['failed'] ?? 0);

            return response()->json(array_merge([
                'success' => $failed === 0,
                'mode' => 'single',
                'message' => $failed > 0
                    ? "Generated {$committed} invoice(s) for {$structure->structure_name} (Session {$session->session_name}); {$failed} failed."
                    : "Generated {$committed} invoice(s) for {$structure->structure_name} (Session {$session->session_name}).",
            ], $result));
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Promoted / Session Fee structure not found.'], 404);
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        }
    }

    /**
     * Resolve target SessionYear for promoted invoice preview/generation (defaulting to latest session).
     *
     * @throws ValidationException
     */
    protected function resolvePromotedTargetSession(mixed $sessionYearId): SessionYear
    {
        if ($sessionYearId !== null && $sessionYearId !== '') {
            return SessionYear::findOrFail((int) $sessionYearId);
        }

        $latest = SessionYear::orderByDesc('id')->first();
        if (!$latest) {
            throw ValidationException::withMessages([
                'session_year_id' => ['No academic session year is available for invoice generation.'],
            ]);
        }

        return $latest;
    }

    /**
     * Permanently delete an unused Inactive draft structure (0 generated invoices).
     */
    public function destroy(int $id): JsonResponse
    {
        $this->authorizeStructureAdmin();
        if (!$this->admissionSchemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        try {
            $this->structureService->deleteUnusedDraftStructure($id);

            return response()->json([
                'success' => true,
                'message' => 'Unused draft Admission Fee Structure deleted.',
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Admission Fee Structure not found.'], 404);
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        }
    }

    /**
     * Read-only active package resolver for Student Admission Form (Editor, Admin, Super Admin).
     */
    public function activeForScope(Request $request): JsonResponse
    {
        $this->authorizeReadScope();

        if (!$this->admissionSchemaReady()) {
            return response()->json([
                'success' => true,
                'tables_available' => false,
                'schema_warning' => self::PENDING_SCHEMA_WARNING,
                'structure' => null,
                'legacy_fallback' => null,
            ]);
        }

        $validated = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'class_id' => 'required|exists:classes,id',
            'session_year_id' => 'required|exists:session_years,id',
        ]);

        $structure = $this->structureService->resolveActiveStructure(
            (int) $validated['branch_id'],
            (int) $validated['class_id'],
            (int) $validated['session_year_id']
        );

        if ($structure) {
            return response()->json([
                'success' => true,
                'tables_available' => true,
                'schema_warning' => null,
                'structure' => $this->formatStructureDto($structure),
                'legacy_fallback' => null,
            ]);
        }

        // Non-blocking informational check on existing legacy Admission Fee Setup fallback
        $legacyAdmissionSetup = FeeSetup::with('category')
            ->where('branch_id', (int) $validated['branch_id'])
            ->where('class_id', (int) $validated['class_id'])
            ->where('session_year_id', (int) $validated['session_year_id'])
            ->where('status', 'Active')
            ->whereHas('category', function ($q): void {
                $q->whereRaw('LOWER(name) = ?', ['admission fee']);
            })
            ->first();

        return response()->json([
            'success' => true,
            'tables_available' => true,
            'schema_warning' => null,
            'structure' => null,
            'legacy_fallback' => $legacyAdmissionSetup ? [
                'fee_setup_id' => (int) $legacyAdmissionSetup->id,
                'category_name' => (string) ($legacyAdmissionSetup->category?->name ?? 'Admission Fee'),
                'amount' => bcadd((string) $legacyAdmissionSetup->amount, '0.00', 2),
            ] : null,
        ]);
    }

    /**
     * Exact server-side BCMath discount preview (authorized via `fees.admission_structures.manage` or `fees.discount.grant`).
     */
    public function discountPreview(Request $request): JsonResponse
    {
        $this->authorizeDiscountPreview();
        if (!$this->admissionSchemaReady()) {
            return $this->pendingSchemaJsonResponse();
        }

        $validated = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'class_id' => 'required|exists:classes,id',
            'session_year_id' => 'required|exists:session_years,id',
            'discount_type' => 'nullable|in:none,fixed,percentage',
            'discount_value' => 'nullable|max:20',
        ]);

        $structure = $this->structureService->resolveActiveStructure(
            (int) $validated['branch_id'],
            (int) $validated['class_id'],
            (int) $validated['session_year_id']
        );

        if (!$structure) {
            return response()->json([
                'success' => false,
                'message' => 'No active Admission Fee Structure found for this scope.',
            ], 404);
        }

        try {
            $discountType = trim((string) ($validated['discount_type'] ?? AdmissionDiscountEngine::TYPE_NONE));
            if ($discountType === '') {
                $discountType = AdmissionDiscountEngine::TYPE_NONE;
            }

            $rawDiscVal = $validated['discount_value'] ?? '0.00';
            $discountValue = $discountType === AdmissionDiscountEngine::TYPE_NONE
                ? '0.00'
                : AdmissionCollectionService::normalizeHttpMonetaryInput(
                    ($rawDiscVal === '' || $rawDiscVal === null) ? '0.00' : $rawDiscVal
                );

            $headsInput = $structure->items->map(static fn ($item): array => [
                'id' => (int) $item->id,
                'sort_order' => (int) $item->sort_order,
                'amount' => bcadd((string) $item->amount, '0.00', 2),
                'is_discountable' => (bool) $item->is_discountable,
                'head_name' => (string) $item->head_name,
                'category_name' => (string) ($item->category?->name ?? 'Admission Fee'),
                'is_tuition_head' => (bool) $item->is_tuition_head,
            ])->values()->all();

            $calculation = AdmissionDiscountEngine::calculate($headsInput, $discountType, $discountValue);

            return response()->json([
                'success' => true,
                'preview' => $calculation,
            ]);
        } catch (ValidationException $e) {
            return $this->validationErrorJson($e);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Normalize HTTP input into BCMath-safe payload consumed by AdmissionFeeStructureService.
     *
     * @return array<string, mixed>
     * @throws ValidationException
     */
    protected function extractValidatedPayload(Request $request): array
    {
        $raw = $request->validate([
            'branch_id' => 'required|integer|exists:branches,id',
            'class_id' => 'required|integer|exists:classes,id',
            'session_year_id' => 'nullable|integer|exists:session_years,id',
            'structure_type' => 'nullable|in:new_admission,promoted',
            'structure_name' => 'required|string|max:150',
            'status' => 'nullable|in:Active,Inactive',
            'replace_active' => 'nullable|boolean',
            'total_amount' => 'required',
            'includes_monthly_tuition' => 'nullable|boolean',
            'tuition_month_number' => 'nullable|integer|min:1|max:12',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.fee_category_id' => 'required|integer|exists:fee_categories,id',
            'items.*.head_name' => 'required|string|max:120',
            'items.*.amount' => 'required',
            'items.*.is_discountable' => 'nullable|boolean',
            'items.*.is_tuition_head' => 'nullable|boolean',
            'items.*.sort_order' => 'nullable|integer|min:0|max:65535',
        ]);

        $normalizedItems = [];
        foreach ($raw['items'] as $idx => $item) {
            $itemAmtStr = AdmissionCollectionService::normalizeHttpMonetaryInput($item['amount']);
            $normalizedItems[] = [
                'fee_category_id' => (int) $item['fee_category_id'],
                'head_name' => trim((string) $item['head_name']),
                'amount' => $this->structureService->validateMonetaryAmount($itemAmtStr, "items.{$idx}.amount"),
                'is_discountable' => (bool) ($item['is_discountable'] ?? true),
                'is_tuition_head' => (bool) ($item['is_tuition_head'] ?? false),
                'sort_order' => isset($item['sort_order']) ? (int) $item['sort_order'] : (($idx + 1) * 10),
            ];
        }

        $includesTuition = (bool) ($raw['includes_monthly_tuition'] ?? false);
        $totalAmtStr = AdmissionCollectionService::normalizeHttpMonetaryInput($raw['total_amount']);

        return [
            'branch_id' => (int) $raw['branch_id'],
            'class_id' => (int) $raw['class_id'],
            'session_year_id' => !empty($raw['session_year_id']) ? (int) $raw['session_year_id'] : null,
            'structure_type' => (string) ($raw['structure_type'] ?? AdmissionFeeStructure::TYPE_NEW_ADMISSION),
            'structure_name' => trim((string) $raw['structure_name']),
            'status' => (string) ($raw['status'] ?? AdmissionFeeStructureService::STATUS_ACTIVE),
            'replace_active' => (bool) ($raw['replace_active'] ?? false),
            'total_amount' => $this->structureService->validateMonetaryAmount($totalAmtStr, 'total_amount'),
            'includes_monthly_tuition' => $includesTuition,
            'tuition_month_number' => $includesTuition ? ($raw['tuition_month_number'] ?? null) : null,
            'notes' => isset($raw['notes']) ? trim((string) $raw['notes']) : null,
            'items' => $normalizedItems,
        ];
    }

    /**
     * Prepare clean presentation DTO for controllers/views (Condition 3 Blade Separation).
     *
     * @return array<string, mixed>
     */
    protected function formatStructureDto(AdmissionFeeStructure $structure): array
    {
        $items = $structure->items->map(static function ($item): array {
            return [
                'id' => (int) $item->id,
                'fee_category_id' => (int) $item->fee_category_id,
                'category_name' => (string) ($item->category?->name ?? 'N/A'),
                'head_name' => (string) $item->head_name,
                'amount' => bcadd((string) $item->amount, '0.00', 2),
                'is_discountable' => (bool) $item->is_discountable,
                'is_tuition_head' => (bool) $item->is_tuition_head,
                'sort_order' => (int) $item->sort_order,
            ];
        })->values()->all();

        $eligibleGross = '0.00';
        foreach ($items as $it) {
            if ($it['is_discountable']) {
                $eligibleGross = bcadd($eligibleGross, $it['amount'], 2);
            }
        }

        $monthNames = [
            1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
            5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
            9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
        ];

        return [
            'id' => (int) $structure->id,
            'branch_id' => (int) $structure->branch_id,
            'branch_name' => (string) ($structure->branch?->branch_name ?? 'N/A'),
            'class_id' => (int) $structure->class_id,
            'class_name' => (string) ($structure->schoolClass?->class_name ?? 'N/A'),
            'session_year_id' => $structure->session_year_id ? (int) $structure->session_year_id : null,
            'session_name' => $structure->session_year_id ? (string) ($structure->sessionYear?->session_name ?? 'N/A') : 'All Sessions',
            'is_all_time' => $structure->session_year_id === null,
            'structure_type' => (string) ($structure->structure_type ?? AdmissionFeeStructure::TYPE_NEW_ADMISSION),
            'type_label' => $structure->displayShortTypeLabel(),
            'package_label' => $structure->displayPackageLabel(),
            'structure_name' => (string) $structure->structure_name,
            'version' => (int) $structure->version,
            'status' => (string) $structure->status,
            'total_amount' => bcadd((string) $structure->total_amount, '0.00', 2),
            'eligible_gross' => $eligibleGross,
            'includes_monthly_tuition' => (bool) $structure->includes_monthly_tuition,
            'tuition_month_number' => $structure->tuition_month_number ? (int) $structure->tuition_month_number : null,
            'tuition_month_name' => $structure->includes_monthly_tuition && $structure->tuition_month_number
                ? ($monthNames[(int) $structure->tuition_month_number] ?? 'Month #' . $structure->tuition_month_number)
                : 'Excluded',
            'notes' => (string) ($structure->notes ?? ''),
            'items_count' => (int) ($structure->items_count ?? count($items)),
            'invoices_count' => (int) ($structure->invoices_count ?? 0),
            'created_by_name' => (string) ($structure->creator?->name ?? 'System'),
            'items' => $items,
        ];
    }

    /**
     * @return array{
     *     branches: \Illuminate\Database\Eloquent\Collection,
     *     classes: \Illuminate\Database\Eloquent\Collection,
     *     sessions: \Illuminate\Database\Eloquent\Collection,
     *     feeCategories: \Illuminate\Database\Eloquent\Collection
     * }
     */
    protected function loadDropdownOptions(): array
    {
        return [
            'branches' => Branch::orderBy('branch_name')->get(),
            'classes' => Classes::all(),
            'sessions' => SessionYear::orderByDesc('id')->get(),
            'feeCategories' => FeeCategory::where('status', 'Active')->orderBy('name')->get(),
        ];
    }

    protected function validationErrorJson(ValidationException $e): JsonResponse
    {
        $first = collect($e->errors())->flatten()->first() ?? $e->getMessage();

        return response()->json([
            'success' => false,
            'message' => $first,
            'errors' => $e->errors(),
        ], 422);
    }
}
