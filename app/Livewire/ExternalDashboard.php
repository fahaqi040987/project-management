<?php

namespace App\Livewire;

use App\Models\ExternalAccess;
use App\Models\TicketHistory;
use App\Models\TicketPriority;
use App\Models\TicketStatus;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Layout('layouts.external')]
class ExternalDashboard extends Component
{
    use WithPagination;

    public $project;

    public $token;

    public $selectedStatus = '';

    public $selectedPriority = null;

    public $searchTerm = '';

    public $totalTickets = 0;

    public $completedTickets = 0;

    public $progressPercentage = 0;

    public $statuses;

    public $priorities;

    public $activeTab = 'tasks';

    public $projectStats = [];

    protected $paginationTheme = 'tailwind';

    protected $listeners = ['refreshData'];

    public function refreshData()
    {
        try {
            $this->loadWidgetData();

            $this->resetPage('tickets');
            $this->resetPage('activities');

            $this->dispatch('data-refreshed');

            session()->flash('message', 'Data refreshed successfully!');
        } catch (Exception $e) {
            session()->flash('error', 'Failed to refresh data. Please try again.');
        }
    }

    public function mount($token)
    {
        $this->token = $token;

        if (! Session::get('external_authenticated_'.$token)) {
            return redirect()->route('external.login', $token);
        }

        $externalAccess = ExternalAccess::where('access_token', $token)
            ->where('is_active', true)
            ->first();

        if (! $externalAccess) {
            abort(404, 'External access not found');
        }

        $this->project = $externalAccess->project;

        $this->statuses = TicketStatus::where('project_id', $this->project->id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $this->priorities = TicketPriority::orderBy('name')->get();

        $externalAccess->updateLastAccessed();

        $this->loadWidgetData();
    }

    public function getTicketsProperty()
    {
        $query = $this->project->tickets()
            ->with(['status', 'priority', 'assignees'])
            ->when($this->selectedStatus, function ($q) {
                $q->where('ticket_status_id', $this->selectedStatus);
            })
            ->when($this->selectedPriority, function ($q) {
                $q->where('priority_id', $this->selectedPriority);
            })
            ->when($this->searchTerm, function ($q) {
                $q->where(function ($query) {
                    $query->where('name', 'like', '%'.$this->searchTerm.'%')
                        ->orWhere('description', 'like', '%'.$this->searchTerm.'%')
                        ->orWhere('uuid', 'like', '%'.$this->searchTerm.'%');
                });
            })
            ->orderBy('id', 'asc');

        return $query->paginate(10, ['*'], 'tickets');
    }

    public function getRecentActivitiesProperty()
    {
        return TicketHistory::whereHas('ticket', function ($q) {
            $q->where('project_id', $this->project->id);
        })
            ->with(['ticket', 'status'])
            ->orderBy('created_at', 'desc')
            ->paginate(10, ['*'], 'activities');
    }

    public function updatingSelectedStatus()
    {
        $this->resetPage('tickets');
    }

    public function updatingSearchTerm()
    {
        $this->resetPage('tickets');
    }

    public function updatingSelectedPriority()
    {
        $this->resetPage('tickets');
    }

    public function clearFilters()
    {
        $this->selectedStatus = '';
        $this->selectedPriority = null;
        $this->searchTerm = '';
        $this->resetPage('tickets');
    }

    public function gotoPage($page, $pageName = 'tickets')
    {
        $this->setPage($page, $pageName);
        $this->dispatch('pagination-updated');
    }

    public function loadWidgetData()
    {
        $remainingDays = null;
        if ($this->project->end_date) {
            $remainingDays = (int) Carbon::now()->diffInDays(Carbon::parse($this->project->end_date), false);
        }

        $this->projectStats = [
            'total_team' => $this->project->users()->count(),
            'total_tickets' => $this->project->tickets()->count(),
            'remaining_days' => $remainingDays,
            'progress_percentage' => $this->project->progress_percentage,
        ];
    }

    public function switchTab($tabName)
    {
        $this->activeTab = $tabName;

        if ($tabName === 'timeline') {
            $this->dispatch('switch-to-timeline');
        }
    }

    public function render()
    {
        return view('livewire.external-dashboard');
    }

    public function logout()
    {
        try {
            if (auth()->check()) {
                auth()->guard()->logout();
            }
        } catch (Throwable $e) {
        }

        Session::forget('external_authenticated_'.$this->token);

        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('external.login', ['token' => $this->token]);
    }
}
