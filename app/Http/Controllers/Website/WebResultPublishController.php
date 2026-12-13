<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\SessionYear;
use App\Models\User;
use App\Services\Website\WebResultPublishService;
use App\Services\Website\WebsiteRevalidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebResultPublishController extends Controller
{
    public function __construct(
        private readonly WebResultPublishService $publishService,
        private readonly WebsiteRevalidationService $revalidationService,
    ) {
    }

    public function index(Request $request): View
    {
        $sessionYears = SessionYear::query()
            ->orderByDesc('session_name')
            ->orderByDesc('id')
            ->get(['id', 'session_name']);

        $selectedSessionId = $request->filled('session_year_id')
            ? (int) $request->query('session_year_id')
            : null;

        $exams = Exam::query()
            ->with('sessionYear:id,session_name')
            ->when($selectedSessionId !== null && $selectedSessionId > 0, static function ($query) use ($selectedSessionId): void {
                $query->where('session_year_id', $selectedSessionId);
            })
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $requestedExamId = $request->filled('exam_id') ? (int) $request->query('exam_id') : null;
        $selectedExam = $requestedExamId !== null
            ? $exams->firstWhere('id', $requestedExamId)
            : null;

        if (!$selectedExam instanceof Exam) {
            $selectedExam = $exams->first();
        }

        $matrix = $selectedExam instanceof Exam
            ? $this->publishService->getExamMatrix($selectedExam)
            : null;

        $canManage = (bool) $request->user()?->hasAccess('website.results.manage');

        return view('pages.website.results.index', compact(
            'sessionYears',
            'selectedSessionId',
            'exams',
            'selectedExam',
            'matrix',
            'canManage'
        ));
    }

    public function publish(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'exam_id'            => ['required', 'integer', 'exists:exams,id'],
            'class_id'           => ['required', 'integer', 'exists:classes,id'],
            'confirm_incomplete' => ['nullable', 'boolean'],
            'publish_note'       => ['nullable', 'string', 'max:255'],
            'session_year_id'    => ['nullable', 'integer'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $exam = Exam::findOrFail((int) $validated['exam_id']);
        $class = Classes::findOrFail((int) $validated['class_id']);

        $this->publishService->publishClass(
            $exam,
            $class,
            $actor,
            isset($validated['publish_note']) ? (string) $validated['publish_note'] : null,
            $request->boolean('confirm_incomplete')
        );

        $this->revalidationService->revalidateAfterCommit(['results-filters'], 'expire', ['/']);

        return redirect()
            ->route('website.results.index', $this->buildRedirectParams($request, $exam))
            ->with('success', "Published \"{$exam->name}\" results for Class {$class->class_name} to the Student Portal.");
    }

    public function unpublish(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'exam_id'         => ['required', 'integer', 'exists:exams,id'],
            'class_id'        => ['required', 'integer', 'exists:classes,id'],
            'publish_note'    => ['nullable', 'string', 'max:255'],
            'session_year_id' => ['nullable', 'integer'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $exam = Exam::findOrFail((int) $validated['exam_id']);
        $class = Classes::findOrFail((int) $validated['class_id']);

        $this->publishService->unpublishClass(
            $exam,
            $class,
            $actor,
            isset($validated['publish_note']) ? (string) $validated['publish_note'] : null
        );

        $this->revalidationService->revalidateAfterCommit(['results-filters'], 'expire', ['/']);

        return redirect()
            ->route('website.results.index', $this->buildRedirectParams($request, $exam))
            ->with('success', "Unpublished \"{$exam->name}\" results for Class {$class->class_name}. Students in this class can no longer view it on the portal.");
    }

    public function bulkPublish(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'exam_id'         => ['required', 'integer', 'exists:exams,id'],
            'publish_note'    => ['nullable', 'string', 'max:255'],
            'session_year_id' => ['nullable', 'integer'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $exam = Exam::findOrFail((int) $validated['exam_id']);

        $result = $this->publishService->bulkPublishReadyClasses(
            $exam,
            $actor,
            isset($validated['publish_note']) ? (string) $validated['publish_note'] : null
        );

        $redirectParams = $this->buildRedirectParams($request, $exam);
        $skippedNote = $result['skippedIncompleteCount'] > 0
            ? " ({$result['skippedIncompleteCount']} incomplete class(es) safely skipped.)"
            : '';

        if ($result['publishedCount'] === 0) {
            return redirect()
                ->route('website.results.index', $redirectParams)
                ->with('warning', "No unpublished ready classes were found for \"{$exam->name}\".{$skippedNote}");
        }

        $this->revalidationService->revalidateAfterCommit(['results-filters'], 'expire', ['/']);

        $classesText = implode(', ', $result['classNames']);

        return redirect()
            ->route('website.results.index', $redirectParams)
            ->with('success', "Published \"{$exam->name}\" for {$result['publishedCount']} ready class(es): {$classesText}.{$skippedNote}");
    }

    /**
     * @return array<string, int>
     */
    private function buildRedirectParams(Request $request, Exam $exam): array
    {
        $params = ['exam_id' => (int) $exam->id];
        if ($request->filled('session_year_id') && (int) $request->input('session_year_id') > 0) {
            $params['session_year_id'] = (int) $request->input('session_year_id');
        }

        return $params;
    }
}
