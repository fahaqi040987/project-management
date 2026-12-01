<?php

declare(strict_types=1);

use App\Filament\Widgets\ProjectTimeline;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function timelineAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));

    return $user;
}

function timelineProject(string $start, string $end, string $name = 'Timeline Project'): Project
{
    return Project::create([
        'name' => $name,
        'ticket_prefix' => 'TLP',
        'start_date' => $start,
        'end_date' => $end,
        'pinned_date' => now(),
    ]);
}

beforeEach(function () {
    Role::firstOrCreate(['name' => 'super_admin']);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

afterEach(function () {
    Carbon::setTestNow();
});

it('renders the timeline widget with the status from the progress service', function () {
    Carbon::setTestNow('2026-06-01');
    $this->actingAs(timelineAdmin());

    timelineProject('2026-01-01', '2026-03-01', 'Overdue Project');

    Livewire::test(ProjectTimeline::class)
        ->assertSee('Overdue Project')
        ->assertSee('Overdue');
});

it('shows a not started status for a project whose start date is in the future', function () {
    Carbon::setTestNow('2026-03-01');
    $this->actingAs(timelineAdmin());

    timelineProject('2026-04-01', '2026-05-01', 'Future Project');

    Livewire::test(ProjectTimeline::class)
        ->assertSee('Future Project')
        ->assertSee('Not Started');
});

it('counts completed tickets through the is_completed flag, not the status name', function () {
    Carbon::setTestNow('2026-06-01');
    $this->actingAs(timelineAdmin());

    $project = timelineProject('2026-01-01', '2026-12-31');
    $customDone = TicketStatus::create([
        'project_id' => $project->id,
        'name' => 'Selesai',
        'sort_order' => 1,
        'color' => '#10B981',
        'is_completed' => true,
    ]);
    $pending = TicketStatus::create([
        'project_id' => $project->id,
        'name' => 'Dikerjakan',
        'sort_order' => 2,
        'color' => '#3B82F6',
        'is_completed' => false,
    ]);

    Ticket::create([
        'project_id' => $project->id,
        'ticket_status_id' => $customDone->id,
        'name' => 'Ticket Selesai',
        'due_date' => '2026-02-01',
    ]);
    Ticket::create([
        'project_id' => $project->id,
        'ticket_status_id' => $pending->id,
        'name' => 'Ticket Jalan',
        'due_date' => '2026-02-01',
    ]);

    $widget = Livewire::test(ProjectTimeline::class)->instance();
    $viewData = (fn (): array => $this->getViewData())->call($widget);
    $stats = $viewData['projects'][0]['ticket_stats'];

    expect($stats['total'])->toBe(2)
        ->and($stats['completed'])->toBe(1)
        ->and($stats['overdue'])->toBe(1);
});
