<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Website\WebAdmissionApplication;
use App\Services\ActivityLogger;
use App\Services\Website\WebsiteAdmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class WebAdmissionController extends Controller
{
    public function __construct(
        private readonly WebsiteAdmissionService $admissionService,
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    public function index(Request $request): View
    {
        $filters = [
            'search'       => trim((string) $request->query('search', '')),
            'target_class' => trim((string) $request->query('target_class', '')),
            'status'       => trim((string) $request->query('status', '')),
            'session_year' => trim((string) $request->query('session_year', '')),
        ];

        $query = WebAdmissionApplication::query()
            ->with(['reviewer:id,name']);

        if ($filters['search'] !== '') {
            $term = $filters['search'];
            $query->where(function ($q) use ($term): void {
                $q->where('tracking_id', 'like', "%{$term}%")
                    ->orWhere('student_name_en', 'like', "%{$term}%")
                    ->orWhere('student_name_bn', 'like', "%{$term}%")
                    ->orWhere('father_name', 'like', "%{$term}%")
                    ->orWhere('mother_name', 'like', "%{$term}%")
                    ->orWhere('guardian_mobile', 'like', "%{$term}%")
                    ->orWhere('birth_certificate_no', 'like', "%{$term}%");
            });
        }

        if (
            $filters['target_class'] !== ''
            && array_key_exists($filters['target_class'], WebAdmissionApplication::CLASS_OPTIONS)
        ) {
            $query->where('target_class', $filters['target_class']);
        }

        if (
            $filters['status'] !== ''
            && in_array($filters['status'], WebAdmissionApplication::STATUSES, true)
        ) {
            $query->where('status', $filters['status']);
        }

        if ($filters['session_year'] !== '') {
            $query->where('session_year', $filters['session_year']);
        }

        $applications = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total'       => WebAdmissionApplication::count(),
            'pending'     => WebAdmissionApplication::where('status', WebAdmissionApplication::STATUS_PENDING)->count(),
            'in_progress' => WebAdmissionApplication::whereIn('status', [
                WebAdmissionApplication::STATUS_CONTACTED,
                WebAdmissionApplication::STATUS_SHORTLISTED,
            ])->count(),
            'admitted'    => WebAdmissionApplication::where('status', WebAdmissionApplication::STATUS_ADMITTED)->count(),
        ];

        $sessions = WebAdmissionApplication::query()
            ->select('session_year')
            ->distinct()
            ->orderByDesc('session_year')
            ->pluck('session_year')
            ->all();

        $canManage = (bool) $request->user()?->hasAccess('website.admissions.manage');

        return view('pages.website.admissions.index', compact(
            'applications',
            'filters',
            'stats',
            'sessions',
            'canManage'
        ));
    }

    public function updateStatus(Request $request, WebAdmissionApplication $webAdmission): RedirectResponse
    {
        $validated = $request->validate([
            'status'      => ['required', Rule::in(WebAdmissionApplication::STATUSES)],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldStatus = (string) $webAdmission->status;
        $newStatus = (string) $validated['status'];
        $newNotes = isset($validated['admin_notes']) && trim((string) $validated['admin_notes']) !== ''
            ? trim((string) $validated['admin_notes'])
            : null;

        DB::transaction(function () use ($webAdmission, $oldStatus, $newStatus, $newNotes, $request): void {
            $webAdmission->update([
                'status'      => $newStatus,
                'admin_notes' => $newNotes,
                'reviewed_by' => $request->user()?->getKey(),
                'reviewed_at' => now(),
            ]);

            $this->activityLogger->logAction(
                'website.admission.reviewed',
                'Website',
                "Updated online admission {$webAdmission->tracking_id} ({$webAdmission->student_name_en}) status from {$oldStatus} to {$newStatus}",
                $webAdmission,
                ['status' => $oldStatus],
                ['status' => $newStatus],
                ['status']
            );
        });

        return back()->with(
            'success',
            "Application {$webAdmission->tracking_id} updated to " . WebAdmissionApplication::STATUS_META[$newStatus]['label'] . '.'
        );
    }

    public function previewPhoto(WebAdmissionApplication $webAdmission): Response
    {
        $resolved = $this->admissionService->resolvePrivateFile(
            $webAdmission->photo_path,
            WebsiteAdmissionService::KIND_PHOTO
        );

        if ($resolved === null) {
            abort(404, 'Applicant photo not found.');
        }

        $filename = $webAdmission->photo_name ?: $resolved['filename'];

        return Storage::disk($resolved['disk'])->response($resolved['storage_path'], $filename, [
            'Content-Type'           => $resolved['mime_type'],
            'Content-Disposition'    => 'inline; filename="' . str_replace('"', '', $filename) . '"',
            'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
            'Pragma'                 => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadDocument(Request $request, WebAdmissionApplication $webAdmission): Response
    {
        $resolved = $this->admissionService->resolvePrivateFile(
            $webAdmission->document_path,
            WebsiteAdmissionService::KIND_DOCUMENT
        );

        if ($resolved === null) {
            abort(404, 'Applicant document not found.');
        }

        $filename = $webAdmission->document_name ?: $resolved['filename'];
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return Storage::disk($resolved['disk'])->response($resolved['storage_path'], $filename, [
            'Content-Type'           => $resolved['mime_type'],
            'Content-Disposition'    => $disposition . '; filename="' . str_replace('"', '', $filename) . '"',
            'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
            'Pragma'                 => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(WebAdmissionApplication $webAdmission): RedirectResponse
    {
        $trackingId = $webAdmission->tracking_id;
        $studentName = $webAdmission->student_name_en;
        $photoPath = $webAdmission->photo_path;
        $documentPath = $webAdmission->document_path;

        DB::transaction(function () use ($webAdmission, $trackingId, $studentName): void {
            $this->activityLogger->logAction(
                'website.admission.deleted',
                'Website',
                "Deleted online admission application {$trackingId} ({$studentName})",
                $webAdmission,
                ['tracking_id' => $trackingId, 'status' => $webAdmission->status],
                null,
                []
            );

            $webAdmission->delete();
        });

        $this->admissionService->deleteFileIfUnreferenced($photoPath, WebsiteAdmissionService::KIND_PHOTO);
        $this->admissionService->deleteFileIfUnreferenced($documentPath, WebsiteAdmissionService::KIND_DOCUMENT);

        return redirect()
            ->route('website.admissions.index')
            ->with('success', "Application {$trackingId} deleted successfully.");
    }
}
