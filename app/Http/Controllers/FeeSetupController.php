<?php

namespace App\Http\Controllers; 

use App\Models\AdmissionFeeStructureItem;
use App\Models\AdmissionInvoiceHeadAllocation;
use App\Models\AdmissionPaymentHeadAllocation;
use App\Models\FeeCategory;
use App\Models\FeeInvoice;
use App\Models\FeeSetup;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\SessionYear;
use App\Models\StudentCustomFee;
use App\Services\FeeSetupCarryForwardService;
use App\Services\MonthlyFeeReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class FeeSetupController extends Controller
{
    // ==========================================
    // Fee Category Methods
    // ==========================================
    
    public function categoryIndex()
    {
        $categories = FeeCategory::with('user')->latest()->get();
        return view('pages.fees.category_index', compact('categories'));
    }

    public function categoryStore(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:fee_categories',
            'description' => 'nullable|string',
            'status' => 'required|in:Active,Inactive',
        ]);

        FeeCategory::create([
            'name' => $request->name,
            'description' => $request->description,
            'status' => $request->status,
            'user_id' => Auth::id(), // কে তৈরি করেছে তার আইডি
        ]);

        return back()->with('success', 'Fee Category Created Successfully!');
    }

    public function categoryDestroy(Request $request, $id)
    {
        $category = FeeCategory::findOrFail($id);

        $inUse = FeeSetup::where('fee_category_id', $category->id)->exists()
            || StudentCustomFee::where('fee_category_id', $category->id)->exists()
            || (Schema::hasTable('admission_fee_structure_items') && AdmissionFeeStructureItem::where('fee_category_id', $category->id)->exists())
            || (Schema::hasTable('admission_invoice_head_allocations') && AdmissionInvoiceHeadAllocation::where('fee_category_id', $category->id)->exists())
            || (Schema::hasTable('admission_payment_head_allocations') && AdmissionPaymentHeadAllocation::where('fee_category_id', $category->id)->exists());

        if ($inUse) {
            $message = "Cannot delete fee category '{$category->name}' because it is referenced by existing fee setups, custom fees, admission structures, or financial ledger snapshots.";
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        $category->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Fee Category Deleted!']);
        }

        return back()->with('success', 'Fee Category Deleted!');
    }


    // ==========================================
    // Fee Setup Methods
    // ==========================================
    
    public function setupIndex(Request $request)
    {
        $branches = Branch::get();
        $classes = Classes::get();
        $sessions = SessionYear::latest()->get();
        $categories = FeeCategory::where('status', 'Active')->get();

        // Count active setups per session for the Session Filter tabs/badges
        $sessionSetupCounts = FeeSetup::select('session_year_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('session_year_id')
            ->pluck('cnt', 'session_year_id')
            ->map(static fn ($c): int => (int) $c)
            ->all();

        $totalAllSetupsCount = array_sum($sessionSetupCounts);

        // Session filter (?session_year_id=all or numeric session ID; defaults cleanly to 'all')
        $rawSessionFilter = $request->query('session_year_id');
        $selectedSessionId = 'all';
        $selectedSessionName = 'All Sessions';

        if ($rawSessionFilter !== null && $rawSessionFilter !== '' && $rawSessionFilter !== 'all' && is_numeric($rawSessionFilter)) {
            $matchedSession = $sessions->firstWhere('id', (int) $rawSessionFilter);
            if ($matchedSession) {
                $selectedSessionId = (int) $matchedSession->id;
                $selectedSessionName = (string) $matchedSession->session_name;
            }
        }

        $setupsQuery = FeeSetup::with(['category', 'schoolClass', 'user', 'branch', 'sessionYear']);
        if ($selectedSessionId !== 'all') {
            $setupsQuery->where('session_year_id', $selectedSessionId);
        }
        $setups = $setupsQuery->latest()->get();

        // Count generated invoices per setup so UI can clearly indicate locked/invoiced rows
        $invoiceCountsBySetup = [];
        if ($setups->isNotEmpty()) {
            $invoiceCountsBySetup = FeeInvoice::whereIn('fee_setup_id', $setups->pluck('id')->all())
                ->select('fee_setup_id', DB::raw('COUNT(*) as cnt'))
                ->groupBy('fee_setup_id')
                ->pluck('cnt', 'fee_setup_id')
                ->map(static fn ($c): int => (int) $c)
                ->all();
        }

        $cloneableSources = app(FeeSetupCarryForwardService::class)->getCloneableSourceSessions();
        $canReconcileMonthlyFees = AdmissionFeeStructureController::userCanGeneratePromotedInvoices(Auth::user());

        return view('pages.fees.setup_index', compact(
            'branches',
            'classes',
            'sessions',
            'categories',
            'setups',
            'sessionSetupCounts',
            'totalAllSetupsCount',
            'selectedSessionId',
            'selectedSessionName',
            'invoiceCountsBySetup',
            'cloneableSources',
            'canReconcileMonthlyFees'
        ));
    }

    /**
     * Read-only preview of cloning fee setups from a source session to a target session.
     */
    public function setupCopyPreview(Request $request, FeeSetupCarryForwardService $carryForwardService): JsonResponse
    {
        $validated = $request->validate([
            'source_session_id'     => 'required|integer|exists:session_years,id',
            'target_session_id'     => 'required|integer|exists:session_years,id',
            'branch_id'             => 'nullable|integer|exists:branches,id',
            'category_ids'          => 'nullable|array',
            'category_ids.*'        => 'integer|exists:fee_categories,id',
            'adjustment_type'       => 'nullable|in:none,flat,percent',
            'adjustment_value'      => 'nullable|numeric',
            'include_admission_fee' => 'nullable|boolean',
        ]);

        try {
            $preview = $carryForwardService->previewClone(
                (int) $validated['source_session_id'],
                (int) $validated['target_session_id'],
                [
                    'branch_id'             => $validated['branch_id'] ?? null,
                    'category_ids'          => $validated['category_ids'] ?? [],
                    'adjustment_type'       => $validated['adjustment_type'] ?? 'none',
                    'adjustment_value'      => $validated['adjustment_value'] ?? '0.00',
                    'include_admission_fee' => (bool) ($validated['include_admission_fee'] ?? false),
                ]
            );

            return response()->json([
                'success' => true,
                'preview' => $preview,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?? $e->getMessage(),
                'errors'  => $e->errors(),
            ], 422);
        }
    }

    /**
     * Execute atomic, idempotent carry-forward clone from source session to target session.
     * Supports optional `preview=1` mode for read-only preview. Review-first: never auto-generates invoices.
     */
    public function setupCopyFromSession(Request $request, FeeSetupCarryForwardService $carryForwardService)
    {
        $validated = $request->validate([
            'source_session_id'     => 'required|integer|exists:session_years,id',
            'target_session_id'     => 'required|integer|exists:session_years,id',
            'branch_id'             => 'nullable|integer|exists:branches,id',
            'category_ids'          => 'nullable|array',
            'category_ids.*'        => 'integer|exists:fee_categories,id',
            'adjustment_type'       => 'nullable|in:none,flat,percent',
            'adjustment_value'      => 'nullable|numeric',
            'include_admission_fee' => 'nullable|boolean',
            'preview'               => 'nullable|boolean',
        ]);

        $options = [
            'branch_id'             => $validated['branch_id'] ?? null,
            'category_ids'          => $validated['category_ids'] ?? [],
            'adjustment_type'       => $validated['adjustment_type'] ?? 'none',
            'adjustment_value'      => $validated['adjustment_value'] ?? '0.00',
            'include_admission_fee' => (bool) ($validated['include_admission_fee'] ?? false),
        ];

        try {
            if (!empty($validated['preview'])) {
                $preview = $carryForwardService->previewClone(
                    (int) $validated['source_session_id'],
                    (int) $validated['target_session_id'],
                    $options
                );

                return response()->json(['success' => true, 'preview' => $preview], 200);
            }

            $summary = $carryForwardService->cloneSessionSetups(
                (int) $validated['source_session_id'],
                (int) $validated['target_session_id'],
                $options,
                (int) Auth::id()
            );

            $msg = "Copied {$summary['created_count']} fee setup(s) from {$summary['source_session_name']} to {$summary['target_session_name']}" .
                ($summary['skipped_count'] > 0 ? " ({$summary['skipped_count']} existing slot(s) skipped)." : '.');

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'summary' => $summary,
                ], 200);
            }

            return redirect()
                ->route('fees.setup.index', ['session_year_id' => $summary['target_session_id']])
                ->with('success', $msg);
        } catch (ValidationException $e) {
            $firstErr = collect($e->errors())->flatten()->first() ?? $e->getMessage();
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $firstErr,
                    'errors'  => $e->errors(),
                ], 422);
            }

            return back()->withErrors($e->errors())->with('error', $firstErr);
        }
    }

    /**
     * Load the 12-class (Play -> Ten) matrix data for Bulk Class x Fee Quick-Edit.
     */
    public function setupMatrixData(Request $request, FeeSetupCarryForwardService $carryForwardService): JsonResponse
    {
        $validated = $request->validate([
            'branch_id'       => 'required|integer|exists:branches,id',
            'session_year_id' => 'required|integer|exists:session_years,id',
            'fee_category_id' => 'required|integer|exists:fee_categories,id',
            'fee_month'       => 'nullable|string|max:50',
        ]);

        $matrix = $carryForwardService->getMatrixData(
            (int) $validated['branch_id'],
            (int) $validated['session_year_id'],
            (int) $validated['fee_category_id'],
            $validated['fee_month'] ?? null
        );

        return response()->json([
            'success' => true,
            'matrix'  => $matrix,
        ], 200);
    }

    /**
     * Atomically save Bulk Class x Fee Matrix amounts across Play -> Ten while protecting invoiced setups.
     */
    public function setupBulkMatrix(Request $request, FeeSetupCarryForwardService $carryForwardService)
    {
        $validated = $request->validate([
            'branch_id'       => 'required|integer|exists:branches,id',
            'session_year_id' => 'required|integer|exists:session_years,id',
            'fee_category_id' => 'required|integer|exists:fee_categories,id',
            'fee_month'       => 'nullable|string|max:50',
            'amounts'         => 'required|array',
        ]);

        try {
            $result = $carryForwardService->bulkUpsertMatrix(
                (int) $validated['branch_id'],
                (int) $validated['session_year_id'],
                (int) $validated['fee_category_id'],
                $validated['fee_month'] ?? null,
                $validated['amounts'],
                (int) Auth::id()
            );

            $parts = [];
            if ($result['created_count'] > 0) {
                $parts[] = "Created {$result['created_count']}";
            }
            if ($result['updated_count'] > 0) {
                $parts[] = "Updated {$result['updated_count']}";
            }
            if ($result['locked_count'] > 0) {
                $parts[] = "Protected {$result['locked_count']} invoiced class(es)";
            }
            $summaryText = !empty($parts)
                ? 'Bulk Matrix Saved: ' . implode(', ', $parts) . '.'
                : 'No fee changes were applied.';

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $summaryText,
                    'result'  => $result,
                ], 200);
            }

            return redirect()
                ->route('fees.setup.index', ['session_year_id' => $result['session_year_id']])
                ->with('success', $summaryText);
        } catch (ValidationException $e) {
            $firstErr = collect($e->errors())->flatten()->first() ?? $e->getMessage();
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $firstErr,
                    'errors'  => $e->errors(),
                ], 422);
            }

            return back()->withErrors($e->errors())->with('error', $firstErr);
        }
    }

    public function setupStore(Request $request)
    {
        $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'class_id' => 'required|exists:classes,id',
            'session_year_id' => 'required|exists:session_years,id',
            'fee_category_id' => 'required|exists:fee_categories,id',
            'amount' => 'required|numeric|min:0',
            'fee_month' => 'nullable|string', // যদি মাসিক ফি হয় (e.g., January)
        ]);

        // চেক করা হচ্ছে একই ক্লাসের একই ফি আগে থেকে সেট করা আছে কিনা
        $exists = FeeSetup::where([
            'branch_id' => $request->branch_id,
            'class_id' => $request->class_id,
            'session_year_id' => $request->session_year_id,
            'fee_category_id' => $request->fee_category_id,
            'fee_month' => $request->fee_month,
        ])->exists();

        if ($exists) {
            return back()->with('error', 'This fee is already set up for this class & month!');
        }

        FeeSetup::create([
            'branch_id' => $request->branch_id,
            'class_id' => $request->class_id,
            'session_year_id' => $request->session_year_id,
            'fee_category_id' => $request->fee_category_id,
            'amount' => $request->amount,
            'fee_month' => $request->fee_month,
            'status' => 'Active',
            'user_id' => Auth::id(),
        ]);

        // Evaluate readiness for target session after Monthly Fee setup creation
        try {
            app(\App\Services\FeeGenerationService::class)->evaluateAndGenerateForSession((int)$request->session_year_id, Auth::id());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Fee generation evaluation after fee setup creation failed: " . $e->getMessage());
        }

        return back()->with('success', 'Fee Setup Completed Successfully!');
    }

    // ক্যাটাগরি এডিট পেজ দেখানোর জন্য
    public function categoryEdit($id)
    {
        $category = FeeCategory::findOrFail($id);
        return view('pages.fees.category_edit', compact('category'));
    }

    // এডিট করা ডাটা সেভ বা আপডেট করার জন্য
    public function categoryUpdate(Request $request, $id)
    {
        $category = FeeCategory::findOrFail($id);

        $request->validate([
            // কমা (,) এর পর $id দিয়েছি যাতে নিজের নামটা ইউনিক চেকিং থেকে বাদ থাকে
            'name' => 'required|string|max:255|unique:fee_categories,name,' . $id,
            'description' => 'nullable|string',
            'status' => 'required|in:Active,Inactive',
        ]);

        $category->update([
            'name' => $request->name,
            'description' => $request->description,
            'status' => $request->status,
        ]);

        return redirect()->route('fees.categories.index')->with('success', 'Fee Category Updated Successfully!');
    }

    public function setupUpdate(Request $request, $id)
    {
        $setup = FeeSetup::findOrFail($id);

        $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'class_id' => 'required|exists:classes,id',
            'session_year_id' => 'required|exists:session_years,id',
            'fee_category_id' => 'required|exists:fee_categories,id',
            'amount' => 'required|numeric|min:0',
            'fee_month' => 'nullable|string',
        ]);

        // চেক করা হচ্ছে অন্য কোনো ফি সেটআপ এই তথ্যের সাথে মেলে কিনা (নিজের আইডি বাদ দিয়ে)
        $exists = FeeSetup::where([
            'branch_id' => $request->branch_id,
            'class_id' => $request->class_id,
            'session_year_id' => $request->session_year_id,
            'fee_category_id' => $request->fee_category_id,
            'fee_month' => $request->fee_month,
        ])->where('id', '!=', $id)->exists();

        if ($exists) {
            return back()->with('error', 'Another fee setup with these details already exists!');
        }

        $setup->update([
            'branch_id' => $request->branch_id,
            'class_id' => $request->class_id,
            'session_year_id' => $request->session_year_id,
            'fee_category_id' => $request->fee_category_id,
            'amount' => $request->amount,
            'fee_month' => $request->fee_month,
        ]);

        // Evaluate readiness for target session after Monthly Fee setup update
        try {
            app(\App\Services\FeeGenerationService::class)->evaluateAndGenerateForSession((int)$request->session_year_id, Auth::id());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Fee generation evaluation after fee setup update failed: " . $e->getMessage());
        }

        return back()->with('success', 'Fee Setup Updated Successfully!');
    }

    public function setupDestroy(Request $request, $id)
    {
        $setup = FeeSetup::findOrFail($id);

        if (FeeInvoice::where('fee_setup_id', $setup->id)->exists()) {
            $message = 'Cannot delete this fee setup because fee invoices have already been generated from it.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        $setup->delete();

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Fee Setup Deleted!']);
        }

        return back()->with('success', 'Fee Setup Deleted!');
    }

    /**
     * Strictly enforce Super Admin and Admin authority for Monthly Fee reconciliation (Option A3-2).
     */
    protected function authorizeMonthlyReconciliationAdmin(): \App\Models\User
    {
        $user = Auth::user();
        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        if (!AdmissionFeeStructureController::userCanGeneratePromotedInvoices($user)) {
            abort(403, 'Only Super Admin and Admin users may preview or reconcile Monthly Fee invoices.');
        }

        return $user;
    }

    /**
     * Dry-run preview of standalone Monthly Fee invoice reconciliation (Option A2-3, A3-2).
     */
    public function monthlyReconciliationPreview(
        Request $request,
        MonthlyFeeReconciliationService $reconciliationService
    ): JsonResponse {
        $this->authorizeMonthlyReconciliationAdmin();
        if (!$reconciliationService->schemaReady()) {
            return response()->json([
                'success' => false,
                'message' => 'Required migration (student_custom_fees.session_year_id) is pending.',
            ], 422);
        }

        $validated = $request->validate([
            'session_year_id' => 'nullable|integer|exists:session_years,id',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'class_id' => 'nullable|integer|exists:classes,id',
            'include_new_admissions' => 'nullable|boolean',
            'reopen_zero_cash_paid' => 'nullable|boolean',
        ]);

        $session = !empty($validated['session_year_id'])
            ? SessionYear::findOrFail((int) $validated['session_year_id'])
            : SessionYear::orderByDesc('id')->first();

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'No academic session year is available.',
            ], 422);
        }

        $branchId = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $classId = !empty($validated['class_id']) ? (int) $validated['class_id'] : null;
        $includeNew = array_key_exists('include_new_admissions', $validated)
            ? (bool) $validated['include_new_admissions']
            : true;
        $reopenZeroPaid = array_key_exists('reopen_zero_cash_paid', $validated)
            ? (bool) $validated['reopen_zero_cash_paid']
            : true;

        $preview = $reconciliationService->preview($session, $branchId, $classId, $includeNew, $reopenZeroPaid);

        return response()->json(array_merge(['success' => true], $preview));
    }

    /**
     * Execute standalone Monthly Fee invoice reconciliation with FeeAdjustmentLog snapshots (Option A2-3, A3-2).
     */
    public function monthlyReconciliationExecute(
        Request $request,
        MonthlyFeeReconciliationService $reconciliationService
    ): JsonResponse {
        $actor = $this->authorizeMonthlyReconciliationAdmin();
        if (!$reconciliationService->schemaReady()) {
            return response()->json([
                'success' => false,
                'message' => 'Required migration (student_custom_fees.session_year_id) is pending.',
            ], 422);
        }

        $validated = $request->validate([
            'session_year_id' => 'nullable|integer|exists:session_years,id',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'class_id' => 'nullable|integer|exists:classes,id',
            'include_new_admissions' => 'nullable|boolean',
            'reopen_zero_cash_paid' => 'nullable|boolean',
        ]);

        $session = !empty($validated['session_year_id'])
            ? SessionYear::findOrFail((int) $validated['session_year_id'])
            : SessionYear::orderByDesc('id')->first();

        if (!$session) {
            return response()->json([
                'success' => false,
                'message' => 'No academic session year is available.',
            ], 422);
        }

        $branchId = !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $classId = !empty($validated['class_id']) ? (int) $validated['class_id'] : null;
        $includeNew = array_key_exists('include_new_admissions', $validated)
            ? (bool) $validated['include_new_admissions']
            : true;
        $reopenZeroPaid = array_key_exists('reopen_zero_cash_paid', $validated)
            ? (bool) $validated['reopen_zero_cash_paid']
            : true;

        $result = $reconciliationService->reconcile(
            $session,
            (int) $actor->id,
            $branchId,
            $classId,
            $includeNew,
            $reopenZeroPaid
        );

        $updated = (int) ($result['updated_count'] ?? 0);

        return response()->json(array_merge([
            'success' => true,
            'message' => "Reconciled {$updated} standalone Monthly Fee invoice(s) for Session {$session->session_name}.",
        ], $result));
    }
}