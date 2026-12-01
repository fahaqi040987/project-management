<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\HasShieldedVisibility;
use App\Models\Project;
use App\Services\ProjectProgressService;
use Carbon\Carbon;
use Filament\Widgets\Widget;

class ProjectTimeline extends Widget
{
    use HasShieldedVisibility;

    protected ?string $heading = 'Project Timeline';

    protected string $view = 'filament.widgets.project-timeline';

    protected int|string|array $columnSpan = 'full';

    public static ?int $sort = 4;

    public string $filter = 'pinned';

    public string $viewMode = 'projects';

    public function getProjects()
    {
        $query = Project::query()
            ->with(['tickets' => function ($q) {
                $q->whereNotNull('due_date')
                    ->with(['status', 'assignees', 'priority']);
            }])
            ->whereNotNull('start_date')
            ->whereNotNull('end_date');

        if ($this->filter === 'pinned') {
            $query->whereNotNull('pinned_date')
                ->orderBy('pinned_date', 'desc');
        } else {
            $query->orderBy('start_date');
        }

        if (! auth()->user()?->isSuperAdmin()) {
            $query->whereHas('members', function ($query) {
                $query->where('users.id', auth()->id());
            });
        }

        return $query->get();
    }

    public function setFilter($filter)
    {
        $this->filter = $filter;
    }

    public function setViewMode($mode)
    {
        $this->viewMode = $mode;
    }

    public function getTotalProjects()
    {
        $query = Project::query()
            ->whereNotNull('start_date')
            ->whereNotNull('end_date');

        if (! auth()->user()?->isSuperAdmin()) {
            $query->whereHas('members', function ($query) {
                $query->where('users.id', auth()->id());
            });
        }

        return [
            'all' => $query->count(),
            'pinned' => $query->whereNotNull('pinned_date')->count(),
        ];
    }

    public function getTimelineRange()
    {
        $projects = $this->getProjects();

        if ($projects->isEmpty()) {
            $startDate = Carbon::now()->startOfMonth();
            $endDate = Carbon::now()->addMonths(6)->endOfMonth();

            return [
                'start' => $startDate,
                'end' => $endDate,
                'months' => [],
                'total_days' => $startDate->diffInDays($endDate),
            ];
        }

        $earliestStart = $projects->min('start_date');
        $latestEnd = $projects->max('end_date');

        $startDate = Carbon::parse($earliestStart)->startOfMonth();
        $endDate = Carbon::parse($latestEnd)->endOfMonth();

        // Extend range to show context
        $startDate->subMonth();
        $endDate->addMonth();

        $months = [];
        $current = $startDate->copy();

        while ($current->lte($endDate)) {
            $months[] = [
                'date' => $current->copy(),
                'label' => $current->format('M Y'),
                'short' => $current->format('M'),
                'days' => $current->daysInMonth,
            ];
            $current->addMonth();
        }

        return [
            'start' => $startDate,
            'end' => $endDate,
            'months' => $months,
            'total_days' => $startDate->diffInDays($endDate),
        ];
    }

    protected function getViewData(): array
    {
        $projects = $this->getProjects();
        $counts = $this->getTotalProjects();
        $timelineRange = $this->getTimelineRange();
        $progressService = app(ProjectProgressService::class);

        $timelineData = [];

        foreach ($projects as $project) {
            if (! $project->start_date || ! $project->end_date) {
                continue;
            }

            $timeline = $progressService->timelineStatus($project);

            if ($timeline['end_date']->lt($timeline['start_date'])) {
                continue;
            }

            // Calculate position and width for Gantt bar
            $rangeStart = $timelineRange['start'];
            $totalRangeDays = $timelineRange['total_days'];

            $startOffset = $rangeStart->diffInDays($timeline['start_date']);
            $endOffset = $rangeStart->diffInDays($timeline['end_date']);

            $leftPercent = ($startOffset / $totalRangeDays) * 100;
            $widthPercent = (($endOffset - $startOffset + 1) / $totalRangeDays) * 100;

            $timelineData[] = [
                'id' => $project->id,
                'name' => $project->name,
                'description' => $project->description,
                'start_date' => $timeline['start_date']->format('d/m/Y'),
                'end_date' => $timeline['end_date']->format('d/m/Y'),
                'start_date_obj' => $timeline['start_date'],
                'end_date_obj' => $timeline['end_date'],
                'total_days' => $timeline['total_days'],
                'past_days' => (int) round($timeline['progress'] * $timeline['total_days']),
                'remaining_days' => (int) Carbon::today()->diffInDays($timeline['end_date'], false),
                'progress_percent' => round($timeline['progress'] * 100, 1),
                'status' => $timeline['status'],
                'status_color' => $timeline['color'],
                'left_percent' => max(0, $leftPercent),
                'width_percent' => min(100 - max(0, $leftPercent), $widthPercent),
                'ticket_stats' => $this->ticketStats($project, $progressService),
                'tickets' => $project->tickets->map(function ($ticket) use ($rangeStart, $totalRangeDays, $progressService) {
                    if (! $ticket->due_date) {
                        return null;
                    }

                    $dueDate = Carbon::parse($ticket->due_date);
                    $dueDayOffset = $rangeStart->diffInDays($dueDate);
                    $duePercent = ($dueDayOffset / $totalRangeDays) * 100;

                    return [
                        'id' => $ticket->id,
                        'name' => $ticket->name,
                        'due_date' => $dueDate->format('d/m/Y'),
                        'due_percent' => max(0, min(100, $duePercent)),
                        'status' => $ticket->status?->name ?? 'No Status',
                        'priority' => $ticket->priority?->name ?? 'No Priority',
                        'assignees' => $ticket->assignees->pluck('name')->join(', '),
                        'is_overdue' => $dueDate->isPast() && $progressService->bucket($ticket) !== 'completed',
                    ];
                })->filter()->values(),
            ];
        }

        // Sort by start date
        usort($timelineData, function ($a, $b) {
            return $a['start_date_obj']->timestamp <=> $b['start_date_obj']->timestamp;
        });

        return [
            'projects' => $timelineData,
            'filter' => $this->filter,
            'viewMode' => $this->viewMode,
            'counts' => $counts,
            'timeline_range' => $timelineRange,
            'today_percent' => ($timelineRange['start']->diffInDays(Carbon::today()) / $timelineRange['total_days']) * 100,
        ];
    }

    /**
     * @return array{total: int, completed: int, overdue: int}
     */
    private function ticketStats(Project $project, ProjectProgressService $progressService): array
    {
        return [
            'total' => $project->tickets->count(),
            'completed' => $project->tickets
                ->filter(fn ($ticket): bool => $progressService->bucket($ticket) === 'completed')
                ->count(),
            'overdue' => $project->tickets
                ->filter(fn ($ticket): bool => $ticket->due_date
                    && Carbon::parse($ticket->due_date)->isPast()
                    && $progressService->bucket($ticket) !== 'completed')
                ->count(),
        ];
    }
}
