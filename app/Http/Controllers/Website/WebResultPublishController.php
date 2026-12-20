<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\SessionYear;
use App\Models\User;
use App\Models\Website\WebPublishedResult;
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
        $branches = Branch::query()
            ->orderBy('id')
            ->get(['id', 'branch_name']);

        $requestedBranchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;
        $selectedBranch = $requestedBranchId !== null
            ? $branches->firstWhere('id', $requestedBranchId)
            : null;

        if (!$selectedBranch instanceof Branch) {
            $selectedBranch = $this->publishService->resolveDefaultBranch() ?? $branches->first();
        }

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

        $matrix = ($selectedExam instanceof Exam && $selectedBranch instanceof Branch)
            ? $this->publishService->getExamMatrix($selectedExam, $selectedBranch)
            : null;

        $defaultResultMode = $selectedExam instanceof Exam
            ? WebPublishedResult::defaultResultModeForExam($selectedExam->name)
            : WebPublishedResult::MODE_SINGLE;

        $canManage = (bool) $request->user()?->hasAccess('website.results.manage');

        return view('pages.website.results.index', compact(
            'branches',
            'selectedBranch',
            'sessionYears',
            'selectedSessionId',
            'exams',
            'selectedExam',
            'matrix',
            'defaultResultMode',
            'canManage'
        ));
    }

    public function publish(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id'          => ['nullable', 'integer', 'exists:branches,id'],
            'exam_id'            => ['required', 'integer', 'exists:exams,id'],
            'class_id'           => ['required', 'integer', 'exists:classes,id'],
            'result_mode'        => ['nullable', 'in:single,combined'],
            'confirm_incomplete' => ['nullable', 'boolean'],
            'publish_note'       => ['nullable', 'string', 'max:255'],
            'session_year_id'    => ['nullable', 'integer'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $exam = Exam::findOrFail((int) $validated['exam_id']);
        $class = Classes::findOrFail((int) $validated['class_id']);
        $branch = isset($validated['branch_id'])
            ? Branch::findOrFail((int) $validated['branch_id'])
            : $this->publishService->resolveDefaultBranch($exam);

        $record = $this->publishService->publishClass(
            $exam,
            $class,
            $actor,
            isset($validated['publish_note']) ? (string) $validated['publish_note'] : null,
            $request->boolean('confirm_incomplete'),
            $branch,
            $validated['result_mode'] ?? null
        );

        $this->revalidationService->revalidateAfterCommit(['results-filters'], 'expire', ['/']);

        $modeLabel = $record->result_mode === WebPublishedResult::MODE_COMBINED ? 'Combined 3-Terms' : 'Single Term';
        $branchText = $branch instanceof Branch ? " ({$branch->branch_name})" : '';

        return redirect()
            ->route('website.results.index', $this->buildRedirectParams($request, $exam))
            ->with('success', "Published \"{$exam->name}\" ({$modeLabel}) results for Class {$class->class_name}{$branchText}.");
    }

    public function updateMode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id'       => ['nullable', 'integer', 'exists:branches,id'],
            'exam_id'         => ['required', 'integer', 'exists:exams,id'],
            'class_id'        => ['required', 'integer', 'exists:classes,id'],
            'result_mode'     => ['required', 'in:single,combined'],
            'session_year_id' => ['nullable', 'integer'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $exam = Exam::findOrFail((int) $validated['exam_id']);
        $class = Classes::findOrFail((int) $validated['class_id']);
        $branch = isset($validated['branch_id'])
            ? Branch::findOrFail((int) $validated['branch_id'])
            : $this->publishService->resolveDefaultBranch($exam);

        abort_unless($branch instanceof Branch, 422, 'A valid branch is required.');

        $record = $this->publishService->updateResultMode(
            $branch,
            $exam,
            $class,
            (string) $validated['result_mode'],
            $actor
        );

        $this->revalidationService->revalidateAfterCommit(['results-filters'], 'expire', ['/']);

        $modeLabel = $record->result_mode === WebPublishedResult::MODE_COMBINED ? 'Combined 3-Terms' : 'Single Term';

        return redirect()
            ->route('website.results.index', $this->buildRedirectParams($request, $exam))
            ->with('success', "Updated \"{$exam->name}\" — Class {$class->class_name} ({$branch->branch_name}) to {$modeLabel} mode.");
    }

    public function unpublish(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id'       => ['nullable', 'integer', 'exists:branches,id'],
            'exam_id'         => ['required', 'integer', 'exists:exams,id'],
            'class_id'        => ['required', 'integer', 'exists:classes,id'],
            'publish_note'    => ['nullable', 'string', 'max:255'],
            'session_year_id' => ['nullable', 'integer'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $exam = Exam::findOrFail((int) $validated['exam_id']);
        $class = Classes::findOrFail((int) $validated['class_id']);
        $branch = isset($validated['branch_id'])
            ? Branch::findOrFail((int) $validated['branch_id'])
            : $this->publishService->resolveDefaultBranch($exam);

        $this->publishService->unpublishClass(
            $exam,
            $class,
            $actor,
            isset($validated['publish_note']) ? (string) $validated['publish_note'] : null,
            $branch
        );

        $this->revalidationService->revalidateAfterCommit(['results-filters'], 'expire', ['/']);

        $branchText = $branch instanceof Branch ? " ({$branch->branch_name})" : '';

        return redirect()
            ->route('website.results.index', $this->buildRedirectParams($request, $exam))
            ->with('success', "Unpublished \"{$exam->name}\" results for Class {$class->class_name}{$branchText}. Students in this branch/class can no longer view it online.");
    }

    public function bulkPublish(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id'       => ['nullable', 'integer', 'exists:branches,id'],
            'exam_id'         => ['required', 'integer', 'exists:exams,id'],
            'result_mode'     => ['nullable', 'in:single,combined'],
            'publish_note'    => ['nullable', 'string', 'max:255'],
            'session_year_id' => ['nullable', 'integer'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $exam = Exam::findOrFail((int) $validated['exam_id']);
        $branch = isset($validated['branch_id'])
            ? Branch::findOrFail((int) $validated['branch_id'])
            : $this->publishService->resolveDefaultBranch($exam);

        $result = $this->publishService->bulkPublishReadyClasses(
            $exam,
            $actor,
            isset($validated['publish_note']) ? (string) $validated['publish_note'] : null,
            $branch,
            $validated['result_mode'] ?? null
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
        $modeLabel = $result['resultMode'] === WebPublishedResult::MODE_COMBINED ? 'Combined 3-Terms' : 'Single Term';
        $branchText = $branch instanceof Branch ? " ({$branch->branch_name})" : '';

        return redirect()
            ->route('website.results.index', $redirectParams)
            ->with('success', "Published \"{$exam->name}\" ({$modeLabel}) for {$result['publishedCount']} ready class(es){$branchText}: {$classesText}.{$skippedNote}");
    }

    /**
     * @return array<string, int>
     */
    private function buildRedirectParams(Request $request, Exam $exam): array
    {
        $params = ['exam_id' => (int) $exam->id];
        if ($request->filled('branch_id') && (int) $request->input('branch_id') > 0) {
            $params['branch_id'] = (int) $request->input('branch_id');
        }
        if ($request->filled('session_year_id') && (int) $request->input('session_year_id') > 0) {
            $params['session_year_id'] = (int) $request->input('session_year_id');
        }

        return $params;
    }
}
