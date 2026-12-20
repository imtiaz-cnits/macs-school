<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Website\PublicResultSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class PublicResultApiController extends Controller
{
    private const PRIVATE_NO_STORE_HEADERS = [
        'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
        'Pragma'                 => 'no-cache',
        'X-Content-Type-Options' => 'nosniff',
    ];

    public function __construct(
        private readonly PublicResultSearchService $resultSearchService,
    ) {
    }

    /**
     * GET /api/v1/website/results/filters
     * Returns published-only cascading filters for the public homepage Dynamic Result Search.
     */
    public function filters(): JsonResponse
    {
        return response()->json(
            $this->resultSearchService->getPublishedFilters(),
            200,
            ['X-Content-Type-Options' => 'nosniff']
        );
    }

    /**
     * POST /api/v1/website/results/report-pdf
     * Streams the official ERP Academic Progress Report PDF binary for a published exam + class.
     */
    public function reportPdf(Request $request): Response|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'branchId'      => ['nullable', 'integer', 'min:1', 'exists:branches,id'],
            'sessionYearId' => ['required', 'integer', 'min:1'],
            'examId'        => ['required', 'integer', 'min:1'],
            'classId'       => ['required', 'integer', 'min:1'],
            'sectionId'     => ['nullable', 'integer', 'min:1'],
            'identifier'    => ['required', 'string', 'min:1', 'max:32'],
            'disposition'   => ['nullable', 'in:inline,attachment'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error'  => 'Validation failed.',
                'code'   => 'WEBSITE_API_VALIDATION_ERROR',
                'errors' => $validator->errors(),
            ], 422, self::PRIVATE_NO_STORE_HEADERS);
        }

        $validated = $validator->validated();
        $disposition = ($validated['disposition'] ?? 'inline') === 'attachment' ? 'attachment' : 'inline';

        $result = $this->resultSearchService->resolveAndGeneratePdf(
            (int) $validated['sessionYearId'],
            (int) $validated['examId'],
            (int) $validated['classId'],
            isset($validated['sectionId']) ? (int) $validated['sectionId'] : null,
            (string) $validated['identifier'],
            isset($validated['branchId']) ? (int) $validated['branchId'] : null
        );

        if (!$result['ok']) {
            return response()->json([
                'error' => $result['error'],
                'code'  => $result['code'],
            ], $result['status'], self::PRIVATE_NO_STORE_HEADERS);
        }

        $pdfBinary = $result['pdf'];
        $filename = $result['filename'];
        $resultMode = $result['resultMode'] ?? 'single';

        return response($pdfBinary, 200, array_merge(self::PRIVATE_NO_STORE_HEADERS, [
            'Content-Type'        => 'application/pdf',
            'Content-Length'      => (string) strlen($pdfBinary),
            'Content-Disposition' => sprintf('%s; filename="%s"', $disposition, $filename),
            'X-Result-Mode'       => $resultMode,
        ]));
    }
}
