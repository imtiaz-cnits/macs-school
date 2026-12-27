<?php

namespace App\Http\Controllers;

use App\Services\StaffAttendanceReportService;
use App\Services\ZktecoService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Shuchkin\SimpleXLSXGen;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffAttendanceController extends Controller
{
    public function __construct(
        protected ZktecoService $zktecoService,
        protected StaffAttendanceReportService $reportService
    ) {
    }

    /**
     * Display the redesigned Staff Attendance console (Daily Logs + Monthly / Date-Range Report).
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $rangeError = null;

        try {
            $filters = $this->reportService->resolveFilters($request);
        } catch (ValidationException $e) {
            $rangeError = collect($e->errors())->flatten()->first() ?? 'Invalid date range selected.';
            $today = Carbon::today('Asia/Dhaka');
            $filters = [
                'mode'        => 'range',
                'view'        => 'summary',
                'date'        => $today->toDateString(),
                'from_date'   => $today->copy()->startOfMonth()->toDateString(),
                'to_date'     => $today->toDateString(),
                'search'      => trim((string) $request->input('search', '')),
                'status'      => '',
                'shift'       => '',
                'designation' => '',
                'teacher_id'  => null,
                'preset'      => 'this_month',
            ];
        }

        $report = $this->reportService->buildReport($filters);
        $options = $this->reportService->loadFilterOptions();
        $connection = $this->zktecoService->getConnectionStatus();

        $canSync = $user?->hasAccess('staff_attendance.sync') ?? false;
        $canSimulate = !app()->isProduction()
            && $this->zktecoService->getMode() === 'simulation'
            && $canSync;

        return view('pages.staff_attendance.index', [
            'report'        => $report,
            'filters'       => $filters,
            'rangeError'    => $rangeError,
            'options'       => $options,
            'connection'    => $connection,
            'canSync'       => $canSync,
            'canSimulate'   => $canSimulate,
            'today'         => Carbon::today('Asia/Dhaka')->toDateString(),
            'thisMonthFrom' => Carbon::today('Asia/Dhaka')->startOfMonth()->toDateString(),
            'thisMonthTo'   => Carbon::today('Asia/Dhaka')->toDateString(),
            'lastMonthFrom' => Carbon::today('Asia/Dhaka')->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'lastMonthTo'   => Carbon::today('Asia/Dhaka')->subMonthNoOverflow()->endOfMonth()->toDateString(),
        ]);
    }

    /**
     * Render standalone A4 print-ready Staff Attendance report (`D4 = A`).
     */
    public function print(Request $request): View
    {
        $filters = $this->reportService->resolveFilters($request);
        $report = $this->reportService->buildReport($filters);
        $orientation = ($report['mode'] === 'range' && $report['view'] === 'summary') ? 'landscape' : 'portrait';

        return view('pages.staff_attendance.print', [
            'report'      => $report,
            'orientation' => $orientation,
        ]);
    }

    /**
     * Export filtered Staff Attendance report as genuine `.xlsx` (default) or UTF-8 BOM `.csv` (`D5 = C`).
     */
    public function export(Request $request): Response|StreamedResponse
    {
        $filters = $this->reportService->resolveFilters($request);
        $report = $this->reportService->buildReport($filters);
        $table = $this->reportService->buildExportTable($report);
        $format = strtolower(trim((string) $request->input('format', 'xlsx')));

        if ($format === 'csv') {
            $filename = $table['filename_base'] . '.csv';
            $headers = [
                'Content-Type'        => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Pragma'              => 'no-cache',
                'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
                'Expires'             => '0',
            ];

            return response()->streamDownload(static function () use ($table): void {
                $handle = fopen('php://output', 'w');
                // UTF-8 BOM for Microsoft Excel compatibility
                fwrite($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

                foreach ($table['metadata'] as $metaRow) {
                    fputcsv($handle, $metaRow);
                }
                fputcsv($handle, []);
                fputcsv($handle, $table['headings']);
                foreach ($table['rows'] as $row) {
                    fputcsv($handle, $row);
                }
                fclose($handle);
            }, $filename, $headers);
        }

        $filename = $table['filename_base'] . '.xlsx';
        $sheetRows = array_merge(
            $table['metadata'],
            [['']],
            [$table['headings']],
            $table['rows']
        );
        $xlsx = SimpleXLSXGen::fromArray($sheetRows, $table['sheet_name']);

        return response((string) $xlsx, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ]);
    }

    /**
     * AJAX action to sync staff attendance logs from the biometric device.
     */
    public function sync(Request $request): JsonResponse
    {
        try {
            $date = $request->input('date', Carbon::today('Asia/Dhaka')->toDateString());
            $count = $this->zktecoService->syncLogs($date);

            return response()->json([
                'success' => true,
                'message' => "Synced {$count} staff attendance logs.",
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Force generate simulated dummy logs for non-production simulation environments only (`D3 = A`).
     */
    public function simulate(Request $request): JsonResponse
    {
        if (app()->isProduction() || $this->zktecoService->getMode() !== 'simulation') {
            return response()->json([
                'success' => false,
                'message' => 'Biometric log simulation is disabled outside simulation mode.',
            ], 403);
        }

        try {
            $date = Carbon::parse($request->input('date', Carbon::today('Asia/Dhaka')->toDateString()), 'Asia/Dhaka');
            $count = $this->zktecoService->generateSimulationLogs($date);

            return response()->json([
                'success' => true,
                'message' => "Simulated swipe logs for {$count} staff members.",
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
