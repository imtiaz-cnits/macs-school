<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserActivityLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ActivityLogController extends Controller
{
    private const EXPORT_LIMIT = 5000;

    /**
     * Canonical list of modules displayed in the filter dropdown.
     *
     * @var list<string>
     */
    private const CANONICAL_MODULES = [
        'Auth',
        'RBAC',
        'Students',
        'Staff',
        'Fees',
        'Expenses',
        'Exams',
        'Attendance',
        'Academic',
        'SMS',
        'Inventory',
        'Website',
        'System',
    ];

    /**
     * Super Admin-only paginated User Activity Logs viewer.
     */
    public function index(Request $request): View
    {
        $filters = [
            'search'        => trim((string) $request->input('search', '')),
            'actor_user_id' => trim((string) $request->input('actor_user_id', '')),
            'module'        => trim((string) $request->input('module', '')),
            'event_type'    => trim((string) $request->input('event_type', '')),
            'date_from'     => trim((string) $request->input('date_from', '')),
            'date_to'       => trim((string) $request->input('date_to', '')),
        ];

        $baseQuery = $this->buildFilteredQuery($filters);

        $stats = [
            'total_events'          => (clone $baseQuery)->count(),
            'auth_events'           => (clone $baseQuery)->where('event_type', 'like', 'auth.%')->count(),
            'data_mutations'        => (clone $baseQuery)->whereIn('event_type', ['model.created', 'model.updated'])->count(),
            'deletes_and_reversals' => (clone $baseQuery)->whereIn('event_type', [
                'model.deleted',
                'action.payment_reversed',
                'action.user_suspended',
            ])->count(),
        ];

        $logs = (clone $baseQuery)
            ->with(['impersonator:id,name,email'])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $users = User::orderBy('name')->get(['id', 'name', 'email']);

        $dbModules = UserActivityLog::query()
            ->select('module')
            ->distinct()
            ->pluck('module')
            ->filter()
            ->map(static fn ($m): string => (string) $m)
            ->all();

        $modules = array_values(array_unique(array_merge(self::CANONICAL_MODULES, $dbModules)));

        $dbEventTypes = UserActivityLog::query()
            ->select('event_type')
            ->distinct()
            ->orderBy('event_type')
            ->pluck('event_type')
            ->filter()
            ->map(static fn ($e): string => (string) $e)
            ->all();

        $eventTypeOptions = [
            ['value' => '', 'label' => 'All Event Types'],
            ['value' => 'group:auth', 'label' => 'All Login & Auth Events'],
            ['value' => 'group:created', 'label' => 'All Created Records'],
            ['value' => 'group:updated', 'label' => 'All Updated Records'],
            ['value' => 'group:deleted', 'label' => 'All Deleted Records'],
            ['value' => 'group:action', 'label' => 'All System & RBAC Actions'],
        ];

        foreach ($dbEventTypes as $slug) {
            $eventTypeOptions[] = [
                'value' => $slug,
                'label' => $this->humanizeEventType($slug),
            ];
        }

        return view('pages.admin.activity_logs.index', [
            'logs'             => $logs,
            'stats'            => $stats,
            'filters'          => $filters,
            'users'            => $users,
            'modules'          => $modules,
            'eventTypeOptions' => $eventTypeOptions,
        ]);
    }

    /**
     * Return full Old-vs-New Diff inspection JSON for a single immutable log entry.
     */
    public function show(int $id): JsonResponse
    {
        $log = UserActivityLog::with([
            'actor:id,name,email',
            'impersonator:id,name,email',
        ])->findOrFail($id);

        $oldValues = is_array($log->old_values) ? $log->old_values : [];
        $newValues = is_array($log->new_values) ? $log->new_values : [];
        $changedFields = is_array($log->changed_fields) ? $log->changed_fields : [];

        $allKeys = array_values(array_unique(array_merge(
            array_keys($oldValues),
            array_keys($newValues),
            $changedFields
        )));

        $changedLookup = array_flip($changedFields);
        $diffRows = [];

        foreach ($allKeys as $field) {
            $hasOld = array_key_exists($field, $oldValues);
            $hasNew = array_key_exists($field, $newValues);
            $oldFormatted = $hasOld ? $this->formatDiffValue($oldValues[$field]) : null;
            $newFormatted = $hasNew ? $this->formatDiffValue($newValues[$field]) : null;

            $diffRows[] = [
                'field'   => (string) $field,
                'old'     => $oldFormatted,
                'new'     => $newFormatted,
                'changed' => isset($changedLookup[$field]) || ($oldFormatted !== $newFormatted),
            ];
        }

        return response()->json([
            'status'  => 'success',
            'success' => true,
            'log'     => [
                'id'                   => (int) $log->id,
                'event_type'           => (string) $log->event_type,
                'event_label'          => $this->humanizeEventType((string) $log->event_type),
                'module'               => (string) $log->module,
                'subject_type'         => $log->subject_type ? class_basename((string) $log->subject_type) : null,
                'subject_id'           => $log->subject_id,
                'subject_label'        => $log->subject_label,
                'description'          => (string) $log->description,
                'actor_user_id'        => $log->actor_user_id,
                'actor_name'           => $log->actor_name_snapshot ?: ($log->actor?->name ?? 'System'),
                'actor_email'          => $log->actor_email_snapshot ?: ($log->actor?->email ?? null),
                'actor_role'           => $log->actor_role_snapshot,
                'impersonator_user_id' => $log->impersonator_user_id,
                'impersonator_name'    => $log->impersonator?->name,
                'impersonator_email'   => $log->impersonator?->email,
                'ip_address'           => $log->ip_address,
                'user_agent'           => $log->user_agent,
                'request_method'       => $log->request_method,
                'request_url'          => $log->request_url,
                'created_at'           => $log->created_at?->format('Y-m-d H:i:s'),
                'created_at_human'     => $log->created_at?->format('d M Y, h:i:s A'),
                'old_values'           => $oldValues,
                'new_values'           => $newValues,
                'changed_fields'       => $changedFields,
                'diff_rows'            => $diffRows,
            ],
        ]);
    }

    /**
     * Stream read-only CSV export of filtered activity logs (max 5,000 rows, formula-injection neutralized).
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = [
            'search'        => trim((string) $request->input('search', '')),
            'actor_user_id' => trim((string) $request->input('actor_user_id', '')),
            'module'        => trim((string) $request->input('module', '')),
            'event_type'    => trim((string) $request->input('event_type', '')),
            'date_from'     => trim((string) $request->input('date_from', '')),
            'date_to'       => trim((string) $request->input('date_to', '')),
        ];

        $query = $this->buildFilteredQuery($filters)
            ->with(['impersonator:id,name,email'])
            ->orderByDesc('id')
            ->limit(self::EXPORT_LIMIT);

        $filename = 'macs-user-activity-logs-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM for Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'ID',
                'Timestamp',
                'Actor Name',
                'Actor Email',
                'Actor Role',
                'Impersonator',
                'Event Type',
                'Module',
                'Subject',
                'Description',
                'Changed Fields',
                'IP Address',
                'Method',
                'URL',
            ]);

            foreach ($query->get() as $log) {
                $impersonatorLabel = $log->impersonator
                    ? "{$log->impersonator->name} ({$log->impersonator->email})"
                    : ($log->impersonator_user_id ? "User #{$log->impersonator_user_id}" : '');

                $changedStr = is_array($log->changed_fields)
                    ? implode(', ', $log->changed_fields)
                    : '';

                fputcsv($out, [
                    (string) $log->id,
                    $log->created_at?->format('Y-m-d H:i:s') ?? '',
                    $this->safeCsvCell($log->actor_name_snapshot ?: 'System'),
                    $this->safeCsvCell($log->actor_email_snapshot ?? ''),
                    $this->safeCsvCell($log->actor_role_snapshot ?? ''),
                    $this->safeCsvCell($impersonatorLabel),
                    $this->safeCsvCell((string) $log->event_type),
                    $this->safeCsvCell((string) $log->module),
                    $this->safeCsvCell((string) ($log->subject_label ?? '')),
                    $this->safeCsvCell((string) $log->description),
                    $this->safeCsvCell($changedStr),
                    $this->safeCsvCell((string) ($log->ip_address ?? '')),
                    $this->safeCsvCell((string) ($log->request_method ?? '')),
                    $this->safeCsvCell((string) ($log->request_url ?? '')),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Cache-Control'       => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<UserActivityLog>
     */
    protected function buildFilteredQuery(array $filters): Builder
    {
        $query = UserActivityLog::query();

        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $query->where(function (Builder $q) use ($term): void {
                $q->where('actor_name_snapshot', 'like', "%{$term}%")
                    ->orWhere('actor_email_snapshot', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
                    ->orWhere('subject_label', 'like', "%{$term}%")
                    ->orWhere('ip_address', 'like', "%{$term}%")
                    ->orWhere('event_type', 'like', "%{$term}%");
            });
        }

        if ($filters['actor_user_id'] !== '' && is_numeric($filters['actor_user_id'])) {
            $query->where('actor_user_id', (int) $filters['actor_user_id']);
        }

        if ($filters['module'] !== '') {
            $query->where('module', $filters['module']);
        }

        if ($filters['event_type'] !== '') {
            match ($filters['event_type']) {
                'group:auth'    => $query->where('event_type', 'like', 'auth.%'),
                'group:created' => $query->where('event_type', 'model.created'),
                'group:updated' => $query->where('event_type', 'model.updated'),
                'group:deleted' => $query->where('event_type', 'model.deleted'),
                'group:action'  => $query->where('event_type', 'like', 'action.%'),
                default         => $query->where('event_type', $filters['event_type']),
            };
        }

        if ($filters['date_from'] !== '') {
            try {
                $from = Carbon::parse($filters['date_from'])->startOfDay();
                $query->where('created_at', '>=', $from);
            } catch (Throwable) {
                // Ignore malformed date filter cleanly
            }
        }

        if ($filters['date_to'] !== '') {
            try {
                $to = Carbon::parse($filters['date_to'])->endOfDay();
                $query->where('created_at', '<=', $to);
            } catch (Throwable) {
                // Ignore malformed date filter cleanly
            }
        }

        return $query;
    }

    /**
     * Neutralize spreadsheet formula injection (`=`, `+`, `-`, `@`, tab, CR) on CSV cells.
     */
    protected function safeCsvCell(string $value): string
    {
        $trimmedLeft = ltrim($value, " \t\r\n");
        if ($trimmedLeft !== '' && in_array($trimmedLeft[0], ['=', '+', '-', '@'], true)) {
            return "'" . $value;
        }

        if ($value !== '' && in_array($value[0], ["\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    protected function formatDiffValue(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_array($value)) {
            $encoded = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return $encoded !== false ? $encoded : '[]';
        }

        return (string) $value;
    }

    protected function humanizeEventType(string $eventType): string
    {
        return match ($eventType) {
            'auth.login'                     => 'Sign In',
            'auth.logout'                    => 'Sign Out',
            'auth.login_failed'              => 'Failed Sign In',
            'auth.login_blocked_suspended'   => 'Blocked Suspended Sign In',
            'auth.lockout'                   => 'Login Lockout',
            'auth.session_expired'           => 'Session Expired',
            'auth.session_suspended'         => 'Session Kicked (Suspended)',
            'auth.impersonation_started'     => 'Impersonation Started',
            'auth.impersonation_stopped'     => 'Impersonation Stopped',
            'model.created'                  => 'Record Created',
            'model.updated'                  => 'Record Updated',
            'model.deleted'                  => 'Record Deleted',
            'action.role_permissions_updated'=> 'Role Permissions Updated',
            'action.user_overrides_updated'  => 'User Overrides Updated',
            'action.user_suspended'          => 'User Suspended',
            'action.user_unsuspended'        => 'User Reactivated',
            'action.fee_setups_cloned'       => 'Fee Setups Cloned',
            'action.fee_setup_bulk_matrix'   => 'Fee Matrix Saved',
            'action.payment_reversed'        => 'Payment Reversed',
            default                          => ucwords(str_replace(['.', '_'], ' ', $eventType)),
        };
    }
}
