<?php

namespace App\Http\Controllers;

use App\Models\Classes;
use App\Models\SessionYear;
use App\Services\ClassWiseFinancialReportService;
use App\Services\DailyFinancialSummaryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Shuchkin\SimpleXLSXGen;

class ClassWiseFinancialReportController extends Controller
{
    protected ClassWiseFinancialReportService $reportService;

    public function __construct(ClassWiseFinancialReportService $reportService)
    {
        $this->reportService = $reportService;
    }

    /**
     * Authorize financial report access via RBAC (`reports.class_wise.view`).
     */
    protected function authorizeAccess(): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        if (!method_exists($user, 'hasAccess') || !$user->hasAccess('reports.class_wise.view')) {
            abort(403, 'Unauthorized access to financial reports.');
        }
    }

    /**
     * Validate and normalize shared report filters across Web, Print, Excel, and PDF endpoints.
     */
    protected function validateAndExtractFilters(Request $request): array
    {
        $request->validate([
            'session_year_id' => 'nullable|exists:session_years,id',
            'period_type'     => 'nullable|in:all,monthly,custom',
            'month'           => 'nullable|string|max:20',
            'year'            => 'nullable|numeric|min:2000|max:2100',
            'start_date'      => 'nullable|date',
            'end_date'        => 'nullable|date|after_or_equal:start_date',
            'class_ids'       => 'nullable|array',
            'class_ids.*'     => 'integer|exists:classes,id',
        ]);

        $classIds = collect($request->input('class_ids', []))
            ->filter(static fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        return [
            'session_year_id' => $request->session_year_id,
            'period_type'     => $request->period_type ?? 'all',
            'month'           => $request->month,
            'year'            => $request->year,
            'start_date'      => $request->start_date,
            'end_date'        => $request->end_date,
            'class_ids'       => $classIds,
        ];
    }

    /**
     * Display the Class-wise Financial Report interactive dashboard view.
     */
    public function index(Request $request)
    {
        $this->authorizeAccess();

        $filters = $this->validateAndExtractFilters($request);
        $reportData = $this->reportService->generateReport($filters);
        $sessions = SessionYear::latest()->get();
        $classes = Classes::all();
        $dailySummary = app(DailyFinancialSummaryService::class)->forToday(null, Auth::user());

        return view('pages.accounts.class_wise_financial_report', array_merge($reportData, [
            'sessions' => $sessions,
            'classes'  => $classes,
            'dailySummary' => $dailySummary,
        ]));
    }

    /**
     * Display the professional printable A4 landscape report.
     */
    public function printReport(Request $request)
    {
        $this->authorizeAccess();

        $filters = $this->validateAndExtractFilters($request);
        $reportData = $this->reportService->generateReport($filters);

        return view('pages.accounts.class_wise_financial_print', $reportData);
    }

    /**
     * Export the filtered report as a genuine Excel (.xlsx) spreadsheet.
     */
    public function exportExcel(Request $request)
    {
        $this->authorizeAccess();

        $filters = $this->validateAndExtractFilters($request);
        $reportData = $this->reportService->generateReport($filters);

        // Build 15-column Excel Table Rows
        $rows = [];

        // Meta headers
        $rows[] = ['MACS SCHOOL & COLLEGE'];
        $rows[] = ['Class-wise Financial Report'];
        $rows[] = ['Academic Session:', $reportData['session_name'], 'Reporting Period:', $reportData['period_label']];
        $rows[] = ['Classes:', $reportData['selected_classes_label'], 'Generated At:', $reportData['generated_at']];
        $rows[] = []; // Blank spacer row

        // Grouped Column Header Row 1 (1 + 5 + 4 + 5 = 15 columns)
        $rows[] = [
            'Class',
            'Due', '', '', '', '',
            'Collected', '', '', '',
            'Outstanding', '', '', '', ''
        ];

        // Column Sub-Header Row 2 (15 columns)
        $rows[] = [
            'Class',
            'Monthly Fee', 'Exam Fees', 'Other Fees', 'Prev. Due', 'Total',
            'Monthly Fee', 'Exam Fees', 'Other Fees', 'Total',
            'Monthly Fee', 'Exam Fees', 'Other Fees', 'Prev. Due', 'Total'
        ];

        // Class Rows
        foreach ($reportData['rows'] as $r) {
            $rows[] = [
                $r['class_name'],
                (float) $r['due']['monthly_fee'],
                (float) $r['due']['exam_fees'],
                (float) $r['due']['other_fees'],
                (float) $r['due']['prev_due'],
                (float) $r['due']['total'],
                (float) $r['collected']['monthly_fee'],
                (float) $r['collected']['exam_fees'],
                (float) $r['collected']['other_fees'],
                (float) $r['collected']['total'],
                (float) $r['outstanding']['monthly_fee'],
                (float) $r['outstanding']['exam_fees'],
                (float) $r['outstanding']['other_fees'],
                (float) $r['outstanding']['prev_due'],
                (float) $r['outstanding']['total']
            ];
        }

        // Grand Total Row
        $gt = $reportData['grand_total'];
        $rows[] = [
            'Grand Total',
            (float) $gt['due']['monthly_fee'],
            (float) $gt['due']['exam_fees'],
            (float) $gt['due']['other_fees'],
            (float) $gt['due']['prev_due'],
            (float) $gt['due']['total'],
            (float) $gt['collected']['monthly_fee'],
            (float) $gt['collected']['exam_fees'],
            (float) $gt['collected']['other_fees'],
            (float) $gt['collected']['total'],
            (float) $gt['outstanding']['monthly_fee'],
            (float) $gt['outstanding']['exam_fees'],
            (float) $gt['outstanding']['other_fees'],
            (float) $gt['outstanding']['prev_due'],
            (float) $gt['outstanding']['total']
        ];

        $filename = 'class_wise_financial_report_' . date('Ymd_His') . '.xlsx';
        $xlsx = SimpleXLSXGen::fromArray($rows, 'Financial Report');

        return response((string) $xlsx, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ]);
    }

    /**
     * Export the filtered report as an A4 Landscape PDF.
     */
    public function exportPdf(Request $request)
    {
        $this->authorizeAccess();

        $filters = $this->validateAndExtractFilters($request);
        $reportData = $this->reportService->generateReport($filters);

        $pdf = Pdf::loadView('pages.accounts.class_wise_financial_pdf', $reportData)
            ->setPaper('a4', 'landscape');

        $filename = 'class_wise_financial_report_' . date('Ymd_His') . '.pdf';

        return $pdf->download($filename);
    }
}

