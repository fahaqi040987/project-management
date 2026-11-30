<?php

declare(strict_types=1);

use App\Models\Epic;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function progressSuperAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));
    $user->givePermissionTo(['view_ticket', 'update_ticket', 'delete_ticket', 'restore_ticket', 'force_delete_ticket']);

    return $user;
}

function progressUser(array $perms = []): User
{
    $user = User::factory()->create();
    if ($perms) {
        $user->givePermissionTo($perms);
    }

    return $user;
}

function progressProject(): Project
{
    return Project::create([
        'name' => 'Test Project',
        'ticket_prefix' => 'TST',
    ]);
}

function progressStatus(Project $project, string $name, bool $completed = false, int $sort = 1): TicketStatus
{
    return TicketStatus::create([
        'project_id' => $project->id,
        'name' => $name,
        'sort_order' => $sort,
        'color' => '#6B7280',
        'is_completed' => $completed,
    ]);
}

function progressTicket(Project $project, ?User $creator = null, array $assignees = [], ?TicketStatus $status = null): Ticket
{
    $status ??= $project->ticketStatuses()->first() ?? progressStatus($project, 'To Do', false, 1);
    $ticket = Ticket::create([
        'project_id' => $project->id,
        'ticket_status_id' => $status->id,
        'name' => 'Test Ticket',
        'created_by' => $creator?->id,
    ]);

    if ($assignees) {
        $ticket->assignees()->attach(collect($assignees)->pluck('id'));
    }

    return $ticket;
}

function progressAttachMember(Project $project, User $user): void
{
    $project->members()->attach($user->id);
}

beforeEach(function () {
    Role::firstOrCreate(['name' => 'super_admin']);
    Role::firstOrCreate(['name' => 'member']);
    Permission::firstOrCreate(['name' => 'view_ticket']);
    Permission::firstOrCreate(['name' => 'update_ticket']);
    Permission::firstOrCreate(['name' => 'delete_ticket']);
    Permission::firstOrCreate(['name' => 'restore_ticket']);
    Permission::firstOrCreate(['name' => 'force_delete_ticket']);
    Permission::firstOrCreate(['name' => 'view_project']);
    Permission::firstOrCreate(['name' => 'view_any_ticket']);
});

describe('ProjectProgress - percentage', function () {
    it('returns 0.0 when project has no tickets', function () {
        $project = progressProject();
        expect($project->progress_percentage)->toBe(0.0);
    });

    it('computes progress from is_completed flag', function () {
        $project = progressProject();
        $completed = progressStatus($project, 'Selesai', true, 3);
        $pending = progressStatus($project, 'To Do', false, 1);

        progressTicket($project, null, [], $completed);
        progressTicket($project, null, [], $pending);
        progressTicket($project, null, [], $pending);
        progressTicket($project, null, [], $pending);

        expect($project->progress_percentage)->toBe(25.0);
    });

    it('counts all completed as 100.0', function () {
        $project = progressProject();
        $completed = progressStatus($project, 'Done', true, 3);
        progressTicket($project, null, [], $completed);
        progressTicket($project, null, [], $completed);

        expect($project->progress_percentage)->toBe(100.0);
    });

    it('ignores status name and relies on is_completed', function () {
        $project = progressProject();
        $customDone = progressStatus($project, 'Selesai', true, 2);
        $customPending = progressStatus($project, 'Bekerja', false, 1);

        progressTicket($project, null, [], $customDone);
        progressTicket($project, null, [], $customPending);

        expect($project->progress_percentage)->toBe(50.0);
    });
});

describe('ProjectProgressService - epicStats & bucket', function () {
    it('buckets custom status with is_completed=true as completed in epicStats', function () {
        $project = progressProject();
        $customDone = progressStatus($project, 'Sudah Beres', true, 3);
        $inProg = progressStatus($project, 'Sedang Jalan', false, 2);
        $todo = progressStatus($project, 'Belum', false, 1);

        $epic = Epic::create([
            'project_id' => $project->id,
            'name' => 'Test Epic',
        ]);

        $t1 = progressTicket($project, null, [], $customDone);
        $t1->update(['epic_id' => $epic->id]);
        $t2 = progressTicket($project, null, [], $inProg);
        $t2->update(['epic_id' => $epic->id]);
        $t3 = progressTicket($project, null, [], $todo);
        $t3->update(['epic_id' => $epic->id]);

        $service = app(\App\Services\ProjectProgressService::class);
        $stats = $service->epicStats($epic);

        expect($stats['total'])->toBe(3)
            ->and($stats['completed'])->toBe(1)
            ->and($stats['in_progress'])->toBe(1)
            ->and($stats['todo'])->toBe(1)
            ->and($stats['progress_percentage'])->toBe(33.0);
    });

    it('returns zeroes when epic has no tickets', function () {
        $project = progressProject();
        $epic = Epic::create([
            'project_id' => $project->id,
            'name' => 'Empty Epic',
        ]);

        $service = app(\App\Services\ProjectProgressService::class);
        $stats = $service->epicStats($epic);

        expect($stats['total'])->toBe(0)
            ->and($stats['completed'])->toBe(0)
            ->and($stats['progress_percentage'])->toBe(0.0);
    });
});

describe('TicketPolicy - delete/forceDelete/restore', function () {
    it('allows creator to delete', function () {
        $creator = progressUser(['delete_ticket']);
        $project = progressProject();
        progressAttachMember($project, $creator);
        $ticket = progressTicket($project, $creator);

        expect($creator->can('delete', $ticket))->toBeTrue();
    });

    it('denies assignee from delete', function () {
        $assignee = progressUser(['delete_ticket']);
        $creator = progressUser();
        $project = progressProject();
        progressAttachMember($project, $creator);
        $ticket = progressTicket($project, $creator, [$assignee]);

        expect($assignee->can('delete', $ticket))->toBeFalse();
    });

    it('denies project member from delete', function () {
        $member = progressUser(['delete_ticket']);
        $creator = progressUser();
        $project = progressProject();
        progressAttachMember($project, $creator);
        progressAttachMember($project, $member);
        $ticket = progressTicket($project, $creator);

        expect($member->can('delete', $ticket))->toBeFalse();
    });

    it('allows super_admin to forceDelete any ticket', function () {
        $admin = progressSuperAdmin();
        $project = progressProject();
        $ticket = progressTicket($project);

        expect($admin->can('forceDelete', $ticket))->toBeTrue();
    });

    it('allows creator to restore', function () {
        $creator = progressUser(['restore_ticket']);
        $project = progressProject();
        progressAttachMember($project, $creator);
        $ticket = progressTicket($project, $creator);

        expect($creator->can('restore', $ticket))->toBeTrue();
    });

    it('denies assignee from restore', function () {
        $assignee = progressUser(['restore_ticket']);
        $creator = progressUser();
        $project = progressProject();
        progressAttachMember($project, $creator);
        $ticket = progressTicket($project, $creator, [$assignee]);

        expect($assignee->can('restore', $ticket))->toBeFalse();
    });
});
