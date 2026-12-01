<?php

declare(strict_types=1);

use App\Filament\Pages\ProjectBoard;
use App\Models\Project;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function boardUser(): User
{
    return User::factory()->create();
}

function boardAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));

    return $user;
}

function boardProject(string $name = 'Board Project', ?string $prefix = null): Project
{
    return Project::create([
        'name' => $name,
        'ticket_prefix' => $prefix ?? strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3)),
    ]);
}

beforeEach(function () {
    Role::firstOrCreate(['name' => 'super_admin']);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('aborts with 403 when mounting a project the user does not belong to', function () {
    $user = boardUser();
    $this->actingAs($user);

    $project = boardProject('Foreign Project');

    $this->get(ProjectBoard::getUrl(['project_id' => $project->id]))->assertForbidden();
});

it('aborts with 404 when the project does not exist', function () {
    $this->actingAs(boardUser());

    $this->get(ProjectBoard::getUrl(['project_id' => 999999]))->assertNotFound();
});

it('mounts a project the user is a member of', function () {
    $user = boardUser();
    $this->actingAs($user);

    $project = boardProject('Own Project', 'OWN');
    $project->members()->attach($user->id);

    $component = Livewire::test(ProjectBoard::class, ['project_id' => $project->id]);

    expect($component->get('selectedProjectId'))->toBe($project->id)
        ->and($component->get('selectedProject')->id)->toBe($project->id);
});

it('only lists projects the user belongs to', function () {
    $user = boardUser();
    $this->actingAs($user);

    $mine = boardProject('My Project', 'MY');
    $mine->members()->attach($user->id);
    boardProject('Their Project', 'THR');

    $component = Livewire::test(ProjectBoard::class);

    expect($component->get('projects')->pluck('id')->all())->toBe([$mine->id]);
});

it('lists every project for super admins', function () {
    $this->actingAs(boardAdmin());

    boardProject('First Project', 'FRS');
    boardProject('Second Project', 'SCN');

    $component = Livewire::test(ProjectBoard::class);

    expect($component->get('projects')->count())->toBe(2);
});

it('filters the project list by search term', function () {
    $user = boardUser();
    $this->actingAs($user);

    $alpha = boardProject('Alpha Website', 'ALP');
    $beta = boardProject('Beta Mobile', 'BET');
    $alpha->members()->attach($user->id);
    $beta->members()->attach($user->id);

    $component = Livewire::test(ProjectBoard::class)
        ->set('searchProject', 'beta');

    expect($component->get('filteredProjects')->pluck('id')->all())->toBe([$beta->id]);
});

it('offers only users assigned to the project tickets as board filters', function () {
    $user = boardUser();
    $user->update(['name' => 'Zoe Member']);
    $this->actingAs($user);

    $outsider = boardUser();
    $outsider->update(['name' => 'Adam Outsider']);

    $project = boardProject('Filter Project', 'FLT');
    $project->members()->attach($user->id);

    $status = \App\Models\TicketStatus::create([
        'project_id' => $project->id,
        'name' => 'To Do',
        'sort_order' => 1,
        'color' => '#6B7280',
        'is_completed' => false,
    ]);

    $ticket = \App\Models\Ticket::create([
        'project_id' => $project->id,
        'ticket_status_id' => $status->id,
        'name' => 'Assigned Ticket',
    ]);
    $ticket->assignees()->attach([$outsider->id, $user->id]);

    $component = Livewire::test(ProjectBoard::class, ['project_id' => $project->id]);

    expect($component->get('projectUsers')->pluck('name')->all())
        ->toBe(['Adam Outsider', 'Zoe Member']);
});
