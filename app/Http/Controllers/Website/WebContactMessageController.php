<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Website\WebContactMessage;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WebContactMessageController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    public function index(Request $request): View
    {
        $filters = [
            'search'     => trim((string) $request->query('search', '')),
            'department' => trim((string) $request->query('department', '')),
            'status'     => trim((string) $request->query('status', '')),
        ];

        $query = WebContactMessage::query()
            ->with(['handler:id,name']);

        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $query->where(function ($q) use ($term): void {
                $q->where('reference_id', 'like', "%{$term}%")
                    ->orWhere('full_name', 'like', "%{$term}%")
                    ->orWhere('mobile', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('message', 'like', "%{$term}%");
            });
        }

        if (
            $filters['department'] !== ''
            && array_key_exists($filters['department'], WebContactMessage::DEPARTMENT_OPTIONS)
        ) {
            $query->where('department', $filters['department']);
        }

        if (
            $filters['status'] !== ''
            && in_array($filters['status'], WebContactMessage::STATUSES, true)
        ) {
            $query->where('status', $filters['status']);
        }

        $messages = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total'       => WebContactMessage::count(),
            'new'         => WebContactMessage::where('status', WebContactMessage::STATUS_NEW)->count(),
            'in_progress' => WebContactMessage::whereIn('status', [
                WebContactMessage::STATUS_IN_PROGRESS,
                WebContactMessage::STATUS_REPLIED,
            ])->count(),
            'resolved'    => WebContactMessage::where('status', WebContactMessage::STATUS_RESOLVED)->count(),
        ];

        $canManage = (bool) $request->user()?->hasAccess('website.contact.manage');

        return view('pages.website.contact-messages.index', compact(
            'messages',
            'filters',
            'stats',
            'canManage'
        ));
    }

    public function updateStatus(Request $request, WebContactMessage $webContactMessage): RedirectResponse
    {
        $validated = $request->validate([
            'status'      => ['required', Rule::in(WebContactMessage::STATUSES)],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldStatus = (string) $webContactMessage->status;
        $newStatus = (string) $validated['status'];
        $newNotes = isset($validated['admin_notes']) && trim((string) $validated['admin_notes']) !== ''
            ? trim((string) $validated['admin_notes'])
            : null;

        DB::transaction(function () use ($webContactMessage, $oldStatus, $newStatus, $newNotes, $request): void {
            $webContactMessage->update([
                'status'      => $newStatus,
                'admin_notes' => $newNotes,
                'handled_by'  => $request->user()?->getKey(),
                'handled_at'  => now(),
            ]);

            $this->activityLogger->logAction(
                'website.contact.reviewed',
                'Website',
                "Updated contact inquiry {$webContactMessage->reference_id} ({$webContactMessage->full_name}) status from {$oldStatus} to {$newStatus}",
                $webContactMessage,
                ['status' => $oldStatus],
                ['status' => $newStatus],
                ['status']
            );
        });

        return back()->with(
            'success',
            "Inquiry {$webContactMessage->reference_id} updated to " . WebContactMessage::STATUS_META[$newStatus]['label'] . '.'
        );
    }

    public function destroy(WebContactMessage $webContactMessage): RedirectResponse
    {
        $refId = $webContactMessage->reference_id;
        $senderName = $webContactMessage->full_name;

        DB::transaction(function () use ($webContactMessage, $refId, $senderName): void {
            $this->activityLogger->logAction(
                'website.contact.deleted',
                'Website',
                "Deleted website contact inquiry {$refId} ({$senderName})",
                $webContactMessage,
                ['reference_id' => $refId, 'status' => $webContactMessage->status],
                null,
                []
            );

            $webContactMessage->delete();
        });

        return redirect()
            ->route('website.contact_messages.index')
            ->with('success', "Contact inquiry {$refId} deleted successfully.");
    }
}
