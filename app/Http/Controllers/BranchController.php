<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Services\StudentIdGeneratorService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Exception;

class BranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $branches = Branch::latest()->get();
            $suggestedNextRange = app(StudentIdGeneratorService::class)->suggestNextBranchRange();

            return response()->json([
                'status'             => 'success',
                'branchData'         => $branches,
                'suggestedNextRange' => $suggestedNextRange,
            ], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Failed to fetch data'], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateBranchPayload($request);

        try {
            $branch = Branch::create([
                'branch_name'      => trim((string) $validated['branch_name']),
                'student_id_start' => $validated['student_id_start'],
                'student_id_end'   => $validated['student_id_end'],
                'user_id'          => $request->user()->id,
            ]);

            return response()->json([
                'status'  => 'success',
                'message' => 'Branch Created',
                'data'    => $branch,
            ], 201);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Creation Failed'], 500);
        }
    }

    public function show($id): JsonResponse
    {
        try {
            $data = Branch::findOrFail($id);
            return response()->json(['status' => 'success', 'data' => $data], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Not Found'], 404);
        }
    }

    public function update(Request $request, $id): JsonResponse
    {
        $branch = Branch::findOrFail($id);
        $validated = $this->validateBranchPayload($request, (int) $branch->id);

        try {
            $branch->update([
                'branch_name'      => trim((string) $validated['branch_name']),
                'student_id_start' => $validated['student_id_start'],
                'student_id_end'   => $validated['student_id_end'],
            ]);

            return response()->json([
                'status'  => 'success',
                'message' => 'Update Successful',
                'data'    => $branch->fresh(),
            ], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Update Failed'], 500);
        }
    }

    /**
     * Validate branch name and optional non-overlapping Student ID serial block.
     *
     * @return array{branch_name: string, student_id_start: int|null, student_id_end: int|null}
     */
    private function validateBranchPayload(Request $request, ?int $ignoreBranchId = null): array
    {
        $rawStart = $request->input('student_id_start');
        $rawEnd = $request->input('student_id_end');

        $request->merge([
            'student_id_start' => ($rawStart === '' || $rawStart === null) ? null : $rawStart,
            'student_id_end'   => ($rawEnd === '' || $rawEnd === null) ? null : $rawEnd,
        ]);

        $validated = $request->validate([
            'branch_name'      => ['required', 'string', 'max:255'],
            'student_id_start' => ['nullable', 'integer', 'min:1', 'max:99999', 'required_with:student_id_end'],
            'student_id_end'   => ['nullable', 'integer', 'min:1', 'max:99999', 'required_with:student_id_start', 'gte:student_id_start'],
        ]);

        $start = isset($validated['student_id_start']) ? (int) $validated['student_id_start'] : null;
        $end = isset($validated['student_id_end']) ? (int) $validated['student_id_end'] : null;

        if ($start !== null && $end !== null) {
            $conflict = Branch::query()
                ->whereNotNull('student_id_start')
                ->whereNotNull('student_id_end')
                ->when($ignoreBranchId !== null, fn ($q) => $q->where('id', '!=', $ignoreBranchId))
                ->where('student_id_start', '<=', $end)
                ->where('student_id_end', '>=', $start)
                ->first();

            if ($conflict !== null) {
                $cStart = str_pad((string) $conflict->student_id_start, 5, '0', STR_PAD_LEFT);
                $cEnd = str_pad((string) $conflict->student_id_end, 5, '0', STR_PAD_LEFT);
                throw ValidationException::withMessages([
                    'student_id_start' => [
                        "Serial range overlaps with {$conflict->branch_name} ({$cStart}–{$cEnd}). Choose a non-overlapping range.",
                    ],
                ]);
            }
        }

        return [
            'branch_name'      => (string) $validated['branch_name'],
            'student_id_start' => $start,
            'student_id_end'   => $end,
        ];
    }

    public function destroy($id): JsonResponse
    {
        try {
            $branch = Branch::findOrFail($id);
            $branch->delete();
            return response()->json(['status' => 'success', 'message' => 'Delete Successful'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Delete Failed'], 500);
        }
    }
}