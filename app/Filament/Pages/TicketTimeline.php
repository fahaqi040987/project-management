<?php

namespace App\Filament\Pages;

use App\Models\Project;
use App\Models\Ticket;
use App\Services\ProjectAccessService;
use Auth;
use Carbon\Carbon;
use Exception;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Log;

class TicketTimeline extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    protected static ?string $navigationLabel = 'Ticket Timeline';

    protected static ?string $title = 'Ticket Timeline';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.pages.ticket-timeline';

    protected static string|\UnitEnum|null $navigationGroup = 'Project Management';

    protected static ?string $slug = 'ticket-timeline/{project_id?}';

    public function getSubheading(): ?string
    {
        return 'View project tickets in Gantt chart timeline';
    }

    public ?string $projectId = null;

    public Collection $projects;

    public ?Project $selectedProject = null;

    public string $searchProject = '';

    protected $listeners = [
        'refreshData' => '$refresh',
    ];

    public function mount($project_id = null): void
    {
        // Pastikan properti selalu terinisialisasi, meski mount gagal di tengah jalan.
        $this->projects = collect();

        try {
            $this->projects = app(ProjectAccessService::class)
                ->accessibleForUser(Auth::user());

            if ($project_id && $this->projects->contains('id', $project_id)) {
                $this->projectId = (string) $project_id;
                $this->selectedProject = Project::find($project_id);
            }
        } catch (Exception $e) {
            Log::error('Error in TicketTimeline mount: '.$e->getMessage());

            Notification::make()
                ->title('Error loading page')
                ->danger()
                ->send();
        }
    }

    public function getFilteredProjectsProperty(): Collection
    {
        return app(ProjectAccessService::class)
            ->filterBySearch($this->projects ?? collect(), $this->searchProject);
    }

    public function updatedProjectId($value): void
    {
        if ($value) {
            $this->selectProject($value);
            // Dispatch event untuk refresh gantt chart
            $this->dispatch('refreshGanttChart');
        } else {
            $this->selectedProject = null;
            $this->projectId = null;

            // Use wire:navigate for SPA-like navigation
            $url = static::getUrl();
            $this->js("Livewire.navigate('{$url}')");
        }
    }

    public function selectProject($projectId): void
    {
        $this->projectId = (string) $projectId;
        $this->selectedProject = Project::find($projectId);

        if ($this->selectedProject && $this->projects->contains('id', $projectId)) {
            // Use wire:navigate for SPA-like navigation
            $url = static::getUrl(['project_id' => $projectId]);
            $this->js("Livewire.navigate('{$url}')");
        } else {
            Notification::make()
                ->title('Project Not Found')
                ->danger()
                ->send();

            $this->selectedProject = null;
            $this->projectId = null;
        }
    }

    public function getTicketsProperty(): Collection
    {
        if (! $this->projectId) {
            return collect();
        }

        return Ticket::select('id', 'name', 'due_date', 'start_date', 'ticket_status_id')
            ->with(['status:id,name,color'])
            ->where('project_id', $this->projectId)
            ->whereNotNull('due_date')
            ->orderBy('due_date')
            ->get();
    }

    public function getGanttDataProperty(): array
    {
        $empty = ['data' => [], 'links' => []];

        if (! $this->selectedProject) {
            return $empty;
        }

        try {
            $tickets = $this->tickets;

            if ($tickets->isEmpty()) {
                return $empty;
            }

            // Ambil status sekali saja. Sebelumnya dilakukan query per ticket (N+1).
            $statuses = $this->selectedProject->ticketStatuses()
                ->orderBy('sort_order')
                ->get(['id', 'name', 'color', 'sort_order']);

            $progressByStatus = $this->statusProgressMap($statuses);

            $ganttTasks = [];
            $now = Carbon::now();

            foreach ($tickets as $ticket) {
                if (! $ticket->due_date) {
                    continue;
                }

                try {
                    // Use start_date if available, otherwise fall back to 7 days before due_date
                    $startDate = $ticket->start_date
                        ? Carbon::parse($ticket->start_date)->startOfDay()
                        : Carbon::parse($ticket->due_date)->startOfDay()->subDays(7);

                    $endDate = Carbon::parse($ticket->due_date)->startOfDay();

                    if ($endDate->lte($startDate)) {
                        $endDate = $startDate->copy()->addDay();
                    }

                    $statusName = $ticket->status->name ?? 'Unknown';
                    $progressPercent = $progressByStatus[$statusName] ?? 0;
                    $progress = $progressPercent / 100;

                    // due_date bertipe date (00:00), jadi bandingkan dengan akhir hari.
                    $isOverdue = $endDate->copy()->endOfDay()->lt($now) && $progressPercent < 100;

                    $taskData = [
                        'id' => (string) $ticket->id,
                        'text' => $this->truncateName($ticket->name ?? 'Untitled Ticket'),
                        'start_date' => $startDate->format('d-m-Y H:i'),
                        'end_date' => $endDate->format('d-m-Y H:i'),
                        'duration' => max(1, (int) $startDate->diffInDays($endDate)),
                        'progress' => max(0, min(1, $progress)),
                        'type' => 'task',
                        'readonly' => true,
                        'color' => $isOverdue ? '#ef4444' : ($ticket->status->color ?? '#3b82f6'),
                        'textColor' => '#ffffff',
                        'status' => $statusName,
                        'is_overdue' => $isOverdue,
                    ];

                    $ganttTasks[] = $taskData;

                } catch (Exception $e) {
                    Log::error('Error processing ticket '.$ticket->id.': '.$e->getMessage());

                    continue;
                }
            }

            return [
                'data' => $ganttTasks,
                'links' => [],
            ];

        } catch (Exception $e) {
            Log::error('Error generating gantt data: '.$e->getMessage());

            return $empty;
        }
    }

    /**
     * Petakan nama status ke persentase progres berdasarkan urutan sort_order.
     *
     * @param  Collection<int, \App\Models\TicketStatus>  $statuses
     * @return array<string, int>
     */
    private function statusProgressMap(Collection $statuses): array
    {
        $total = $statuses->count();

        if ($total === 0) {
            return [];
        }

        $map = [];

        foreach ($statuses->values() as $index => $status) {
            $map[$status->name] = (int) round((($index + 1) / $total) * 100);
        }

        return $map;
    }

    private function truncateName(?string $name, int $length = 50): string
    {
        return Str::limit($name ?? 'Untitled Ticket', $length, '...');
    }
}
