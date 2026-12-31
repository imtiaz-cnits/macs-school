<?php

namespace App\Http\Controllers;

use App\Exceptions\ZktecoBusyException;
use App\Services\StaffAttendanceReportService;
use App\Services\ZktecoService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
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

        $lastSynced = $this->zktecoService->getLastStaffSyncedAt();

        return view('pages.staff_attendance.index', [
            'report'        => $report,
            'filters'       => $filters,
            'rangeError'    => $rangeError,
            'options'       => $options,
            'connection'    => $connection,
            'canSync'       => $canSync,
            'canSimulate'   => $canSimulate,
            'lastSyncedAt'  => $lastSynced?->format('h:i:s A'),
            'lastSyncedIso' => $lastSynced?->toIso8601String(),
            'today'         => Carbon::today('Asia/Dhaka')->toDateString(),
            'thisMonthFrom' => Carbon::today('Asia/Dhaka')->startOfMonth()->toDateString(),
            'thisMonthTo'   => Carbon::today('Asia/Dhaka')->toDateString(),
            'lastMonthFrom' => Carbon::today('Asia/Dhaka')->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'lastMonthTo'   => Carbon::today('Asia/Dhaka')->subMonthNoOverflow()->endOfMonth()->toDateString(),
        ]);
    }

    /**
     * Read-only JSON endpoint for non-blocking Daily Logs auto-refresh on `/staff-attendance`.
     * NEVER opens a ZKTeco device socket — reads only local database rows and cached last-sync timestamp.
     */
    public function dailyData(Request $request): JsonResponse
    {
        $dailyRequest = $request->duplicate(array_merge($request->query(), ['mode' => 'daily']));
        $filters = $this->reportService->resolveFilters($dailyRequest);
        $filters['mode'] = 'daily';
        $filters['view'] = 'daily';

        $report = $this->reportService->buildReport($filters);
        $lastSynced = $this->zktecoService->getLastStaffSyncedAt();

        return response()->json([
            'success'         => true,
            'date'            => $filters['date'],
            'period_label'    => $report['period_label'],
            'kpi'             => $report['kpi'],
            'rows'            => $report['rows'],
            'last_synced_at'  => $lastSynced?->format('h:i:s A'),
            'last_synced_iso' => $lastSynced?->toIso8601String(),
            'refreshed_at'    => Carbon::now('Asia/Dhaka')->format('h:i:s A'),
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
     * AJAX action to force-sync staff attendance logs from the biometric device (bypasses 30s cooldown,
     * still guarded by shared `Cache::lock('zkteco_device_io')`).
     */
    public function sync(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first('date') ?: 'Invalid date format. Expected YYYY-MM-DD.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $date = $validator->validated()['date'] ?? Carbon::today('Asia/Dhaka')->toDateString();
            $count = $this->zktecoService->syncLogs($date);
            $lastSynced = $this->zktecoService->getLastStaffSyncedAt();

            return response()->json([
                'success'         => true,
                'message'         => "Synced {$count} staff attendance logs.",
                'last_synced_at'  => $lastSynced?->format('h:i:s A'),
                'last_synced_iso' => $lastSynced?->toIso8601String(),
            ]);
        } catch (ZktecoBusyException $e) {
            return response()->json([
                'success' => false,
                'busy'    => true,
                'message' => $e->getMessage(),
            ], 409);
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
