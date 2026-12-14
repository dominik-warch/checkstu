<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TaskOccurrence;
use App\Support\OccurrencePresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ArchiveController extends Controller
{
    /** Most-recently-completed 200 occurrences; older history isn't needed day-to-day. */
    private const LIMIT = 200;

    public function index(Request $request): Response
    {
        $scope = $request->string('scope', 'mine')->toString(); // 'all' | 'mine'

        $occurrences = TaskOccurrence::query()
            ->visibleTo($request->user())
            ->whereNotNull('completed_at')
            ->when($scope === 'mine', fn ($q) => $q->mine($request->user()))
            ->with(['task.categories', 'task.assignees', 'completedBy'])
            ->orderByDesc('completed_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (TaskOccurrence $o) => OccurrencePresenter::toArray($o, $request->user()))
            ->values();

        return Inertia::render('archive/index', [
            'occurrences' => $occurrences,
            'filters' => ['scope' => $scope],
            // Deleted tasks you could bring back (same rule as deleting them).
            'deleted' => Task::onlyTrashed()
                ->latest('deleted_at')
                ->limit(50)
                ->get()
                ->filter(fn (Task $task) => $request->user()->can('delete', $task))
                ->map(fn (Task $task) => ['id' => $task->id, 'title' => $task->title])
                ->values(),
            'can' => [
                'completeOnBehalf' => $request->user()->can('completeOnBehalf', Task::class),
            ],
        ]);
    }
}
