<?php

namespace App\Filament\Pages;

use App\Models\Project;
use Filament\Pages\Page;

class ProjectTimeline extends Page
{
    protected string $view = 'filament.pages.project-timeline';

    protected static ?string $navigationLabel = 'Project Timeline';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|\UnitEnum|null $navigationGroup = 'Project Management';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'project-timeline';

    public array $counts = [];

    public array $ganttData = ['data' => [], 'links' => []];

    public function mount(): void
    {
        $this->loadData();
    }

    public function loadData(): void
    {
        $this->counts = $this->getViewData();
        $this->ganttData = $this->getGanttData();
    }

    public function getProjects()
    {
        $query = Project::query()
            ->whereNotNull('start_date')
            ->whereNotNull('end_date')
            ->orderBy('start_date');

        if (! auth()->user()?->isSuperAdmin()) {
            $query->whereHas('members', function ($query) {
                $query->where('users.id', auth()->id());
            });
        }

        return $query->get();
    }

    public function getGanttData(): array
    {
        $projects = $this->getProjects();

        if ($projects->isEmpty()) {
            return ['data' => [], 'links' => []];
        }

        $ganttTasks = [];
        $progressService = app(\App\Services\ProjectProgressService::class);

        foreach ($projects as $project) {
            $timeline = $progressService->timelineStatus($project);

            $ganttTasks[] = [
                'id' => $project->id,
                'text' => $project->name,
                'start_date' => $timeline['start_date']->format('d-m-Y H:i'),
                'end_date' => $timeline['end_date']->format('d-m-Y H:i'),
                'duration' => $timeline['total_days'],
                'progress' => $timeline['progress'],
                'status' => $timeline['status'],
                'color' => $timeline['color'],
                'is_overdue' => $timeline['is_overdue'],
            ];
        }

        return [
            'data' => $ganttTasks,
            'links' => [],
        ];
    }

    public function getViewData(): array
    {
        $allQuery = Project::query()
            ->whereNotNull('start_date')
            ->whereNotNull('end_date');

        if (! auth()->user()?->isSuperAdmin()) {
            $allQuery->whereHas('members', function ($query) {
                $query->where('users.id', auth()->id());
            });
        }

        return [
            'all' => $allQuery->count(),
        ];
    }
}
