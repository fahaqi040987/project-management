<?php

namespace App\Filament\Pages;

use App\Models\Epic;
use App\Services\ProjectAccessService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;

class EpicsOverview extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    protected string $view = 'filament.pages.epics-overview';

    protected static string|\UnitEnum|null $navigationGroup = 'Project Management';

    protected static ?string $navigationLabel = 'Epics';

    protected static ?string $title = 'Epics Overview';

    protected static ?int $navigationSort = 7;

    public function getSubheading(): ?string
    {
        return 'Manage and track project epics with their associated tickets and progress';
    }

    protected static ?string $slug = 'epics-overview/{project_id?}';

    public Collection $epics;

    public array $expandedEpics = [];

    public ?int $selectedProjectId = null;

    public Collection $availableProjects;

    public string $searchProject = '';

    public function mount($project_id = null): void
    {
        $this->loadAvailableProjects();

        if ($project_id && $this->availableProjects->contains('id', $project_id)) {
            $this->selectedProjectId = (int) $project_id;
        } elseif ($project_id && ! $this->availableProjects->contains('id', $project_id)) {
            Notification::make()
                ->title('Project Not Found')
                ->body('The selected project was not found or you do not have access to it.')
                ->danger()
                ->send();
            $this->redirect(static::getUrl());
        }

        $this->loadEpics();
        $this->expandedEpics = $this->epics->pluck('id')->toArray();
    }

    public function loadAvailableProjects(): void
    {
        $this->availableProjects = app(ProjectAccessService::class)
            ->accessibleForUser(auth()->user());
    }

    public function getFilteredProjectsProperty(): Collection
    {
        return app(ProjectAccessService::class)->filterBySearch($this->availableProjects, $this->searchProject);
    }

    public function loadEpics(): void
    {
        $query = Epic::with([
            'project',
            'tickets' => function ($query) {
                $query->with(['status', 'assignees', 'creator']);
            },
        ])
            ->orderBy('start_date', 'asc');

        if ($this->selectedProjectId) {
            $query->where('project_id', $this->selectedProjectId);
        }

        $this->epics = $query->get();
    }

    public function updatedSelectedProjectId($value): void
    {
        $this->selectedProjectId = $value ? (int) $value : null;

        if ($this->selectedProjectId) {
            $url = static::getUrl(['project_id' => $this->selectedProjectId]);
            $this->js("Livewire.navigate('{$url}')");
        } else {
            $url = static::getUrl();
            $this->js("Livewire.navigate('{$url}')");
        }

        $this->loadEpics();
        $this->expandedEpics = $this->epics->pluck('id')->toArray();
    }

    public function toggleEpic(int $epicId): void
    {
        if (in_array($epicId, $this->expandedEpics)) {
            $this->expandedEpics = array_diff($this->expandedEpics, [$epicId]);
        } else {
            $this->expandedEpics[] = $epicId;
        }
    }

    public function isExpanded(int $epicId): bool
    {
        return in_array($epicId, $this->expandedEpics);
    }

    public function getEpicStats(Epic $epic): array
    {
        return app(\App\Services\ProjectProgressService::class)->epicStats($epic);
    }

    public function getTicketAssigneesDisplay($ticket): string
    {
        if ($ticket->assignees->isEmpty()) {
            return 'Unassigned';
        }

        $names = $ticket->assignees->pluck('name')->toArray();

        if (count($names) <= 2) {
            return implode(', ', $names);
        }

        return $names[0].', '.$names[1].' +'.(count($names) - 2).' more';
    }

    #[On('epic-created')]
    #[On('epic-updated')]
    #[On('epic-deleted')]
    #[On('ticket-created')]
    #[On('ticket-updated')]
    #[On('ticket-deleted')]
    public function refreshEpics(): void
    {
        $this->loadEpics();

        $currentEpicIds = $this->epics->pluck('id')->toArray();
        $this->expandedEpics = array_intersect($this->expandedEpics, $currentEpicIds);

        Notification::make()
            ->title('Data refreshed')
            ->success()
            ->send();
    }
}
