<?php

namespace App\Http\Controllers;

use App\Models\SessionYear;
use App\Services\FeeGenerationService;
use App\Services\FeeSetupCarryForwardService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Exception;

class SessionYearController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $sessions = SessionYear::latest()->get();
            $service = app(FeeGenerationService::class);
            $carryForwardService = app(FeeSetupCarryForwardService::class);

            $sessions->transform(function ($s) use ($service) {
                try {
                    $statusInfo = $service->getSessionGenerationStatus((int)$s->id);
                    $s->generation_status = $statusInfo['status'] ?? 'pending';
                    $s->status_details = $statusInfo;
                } catch (\Throwable $e) {
                    $s->generation_status = 'pending';
                    $s->status_details = null;
                }
                return $s;
            });

            $cloneableSources = $carryForwardService->getCloneableSourceSessions()->values()->all();

            return response()->json([
                'status'            => 'success',
                'sessionData'       => $sessions,
                'cloneable_sources' => $cloneableSources,
            ], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Failed to fetch data'], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_name'          => 'required|string|max:255',
            'copy_from_session_id'  => 'nullable|integer|exists:session_years,id',
            'adjustment_type'       => 'nullable|in:none,flat,percent',
            'adjustment_value'      => 'nullable|numeric',
            'include_admission_fee' => 'nullable|boolean',
        ]);

        try {
            $actorId = (int) ($request->user()?->id ?? \Illuminate\Support\Facades\Auth::id());
            $copyFromId = !empty($validated['copy_from_session_id']) ? (int) $validated['copy_from_session_id'] : null;

            $cloneSummary = null;
            $evalResult = null;

            if ($copyFromId !== null) {
                $carryForwardService = app(FeeSetupCarryForwardService::class);

                // Atomic create + carry-forward clone (Review-First: NEVER auto-generates invoices!)
                [$session, $cloneSummary] = DB::transaction(function () use ($validated, $actorId, $copyFromId, $carryForwardService): array {
                    $createdSession = SessionYear::create([
                        'session_name' => $validated['session_name'],
                        'user_id'      => $actorId,
                    ]);

                    $summary = $carryForwardService->cloneSessionSetups(
                        $copyFromId,
                        (int) $createdSession->id,
                        [
                            'adjustment_type'       => $validated['adjustment_type'] ?? 'none',
                            'adjustment_value'      => $validated['adjustment_value'] ?? '0.00',
                            'include_admission_fee' => (bool) ($validated['include_admission_fee'] ?? false),
                        ],
                        $actorId
                    );

                    return [$createdSession, $summary];
                });

                $statusSnapshot = $cloneSummary['status_snapshot'] ?? null;
                $evalResult = [
                    'evaluated' => false,
                    'status'    => $statusSnapshot['status'] ?? 'pending_students',
                    'reason'    => $statusSnapshot['reason'] ?? 'Fee setups inherited successfully. Review amounts before generating invoices.',
                    'details'   => $statusSnapshot,
                ];
            } else {
                $session = SessionYear::create([
                    'session_name' => $validated['session_name'],
                    'user_id'      => $actorId,
                ]);

                // Existing readiness-aware evaluation when created without carry-forward
                try {
                    $evalResult = app(FeeGenerationService::class)->evaluateAndGenerateForSession((int) $session->id, $actorId);
                } catch (\Throwable $e) {
                    Log::warning("Fee generation initial evaluation failed for session {$session->id}: " . $e->getMessage());
                    $evalResult = ['evaluated' => false, 'status' => 'failed', 'reason' => $e->getMessage()];
                }
            }

            $message = $cloneSummary !== null
                ? "Session '{$session->session_name}' created and inherited {$cloneSummary['created_count']} fee setup(s) from {$cloneSummary['source_session_name']}. Review amounts before generating invoices."
                : 'Session Created';

            return response()->json([
                'status'             => 'success',
                'message'            => $message,
                'id'                 => $session->id,
                'generation_status'  => $evalResult['status'] ?? 'pending',
                'generation_details' => $evalResult,
                'clone_summary'      => $cloneSummary,
            ], 201);
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();

            return response()->json([
                'status'  => 'error',
                'message' => $firstMessage,
                'errors'  => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Creation Failed: ' . $e->getMessage()], 500);
        }
    }

    /**
     * One-click carry-forward clone of active fee setups from a source session into target session `{id}`.
     * Review-first safety: strictly clones fee_setups only — never auto-generates fee_invoices.
     */
    public function copyFees(Request $request, $id): JsonResponse
    {
        $validated = $request->validate([
            'source_session_id'     => 'required|integer|exists:session_years,id',
            'branch_id'             => 'nullable|integer|exists:branches,id',
            'category_ids'          => 'nullable|array',
            'category_ids.*'        => 'integer|exists:fee_categories,id',
            'adjustment_type'       => 'nullable|in:none,flat,percent',
            'adjustment_value'      => 'nullable|numeric',
            'include_admission_fee' => 'nullable|boolean',
        ]);

        try {
            $targetSession = SessionYear::findOrFail($id);
            $actorId = (int) ($request->user()?->id ?? \Illuminate\Support\Facades\Auth::id());

            $summary = app(FeeSetupCarryForwardService::class)->cloneSessionSetups(
                (int) $validated['source_session_id'],
                (int) $targetSession->id,
                [
                    'branch_id'             => $validated['branch_id'] ?? null,
                    'category_ids'          => $validated['category_ids'] ?? [],
                    'adjustment_type'       => $validated['adjustment_type'] ?? 'none',
                    'adjustment_value'      => $validated['adjustment_value'] ?? '0.00',
                    'include_admission_fee' => (bool) ($validated['include_admission_fee'] ?? false),
                ],
                $actorId
            );

            $statusSnapshot = $summary['status_snapshot'] ?? null;

            return response()->json([
                'status'            => 'success',
                'message'           => "Copied {$summary['created_count']} fee setup(s) from {$summary['source_session_name']} to {$summary['target_session_name']}" .
                    ($summary['skipped_count'] > 0 ? " ({$summary['skipped_count']} existing skipped)." : '. Review amounts in Fee Setup before generating invoices.'),
                'summary'           => $summary,
                'generation_status' => $statusSnapshot['status'] ?? 'pending',
                'status_details'    => $statusSnapshot,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status'  => 'not_found',
                'message' => "Academic session ID {$id} was not found.",
            ], 404);
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?? $e->getMessage();

            return response()->json([
                'status'  => 'error',
                'message' => $firstMessage,
                'errors'  => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Failed to copy fee setups: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function generateAnnualFees(Request $request, $id): JsonResponse
    {
        try {
            $session = SessionYear::findOrFail($id);
            $userId = $request->user()?->id ?? \Illuminate\Support\Facades\Auth::id();
            $result = app(FeeGenerationService::class)->evaluateAndGenerateForSession((int)$session->id, $userId);

            if (($result['status'] ?? '') === 'setup_conflict' || ($result['has_conflict'] ?? false)) {
                return response()->json([
                    'status'  => 'conflict',
                    'message' => $result['reason'] ?? 'Inspection Required: Play Setup Conflict Detected. Generation rejected.',
                    'details' => $result,
                ], 422);
            }

            if (!$result['evaluated']) {
                return response()->json([
                    'status'  => 'pending',
                    'message' => $result['reason'] ?? 'Prerequisites not met for annual invoice generation.',
                    'details' => $result,
                ], 200);
            }

            if (isset($result['result']) && !($result['result']['success'] ?? false)) {
                return response()->json([
                    'status'  => 'error',
                    'message' => $result['result']['error'] ?? 'Invoice generation failed.',
                    'details' => $result,
                ], 500);
            }

            $generated = $result['generated'] ?? 0;
            $skipped   = $result['skipped'] ?? 0;

            return response()->json([
                'status'  => 'success',
                'message' => "Annual Fee Generation completed for session '{$session->session_name}'. Generated: {$generated}, Skipped: {$skipped}.",
                'details' => $result,
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'status'  => 'not_found',
                'message' => "Academic session ID {$id} was not found.",
            ], 404);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Failed to process annual fee generation: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function show($id): JsonResponse
    {
        try {
            $data = SessionYear::findOrFail($id);
            return response()->json(['status' => 'success', 'data' => $data], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Not Found'], 404);
        }
    }

    public function update(Request $request, $id): JsonResponse
    {
        $request->validate(['session_name' => 'required|string|max:255']);
        try {
            $session = SessionYear::findOrFail($id);
            $session->update(['session_name' => $request->session_name]);
            return response()->json(['status' => 'success', 'message' => 'Update Successful'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Update Failed'], 500);
        }
    }

    public function destroy($id): JsonResponse
    {
        try {
            $session = SessionYear::findOrFail($id);
            $session->delete();
            return response()->json(['status' => 'success', 'message' => 'Delete Successful'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Delete Failed'], 500);
        }
    }
}