<?php

declare(strict_types=1);

use App\Models\Epic;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Carbon\Carbon;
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

function progressTimelineProject(string $start, string $end): Project
{
    return Project::create([
        'name' => 'Timeline Project',
        'ticket_prefix' => 'TLP',
        'start_date' => $start,
        'end_date' => $end,
    ]);
}

function progressStatus(Project $project, string $name, bool $completed = false, int $sort = 1, string $color = '#6B7280'): TicketStatus
{
    return TicketStatus::create([
        'project_id' => $project->id,
        'name' => $name,
        'sort_order' => $sort,
        'color' => $color,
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

describe('ProjectProgressService - badgeColor', function () {
    it('returns a Filament palette built from the per-project hex color', function () {
        $project = progressProject();
        $status = progressStatus($project, 'Selesai', true, 3, '#10B981');

        $color = app(\App\Services\ProjectProgressService::class)->badgeColor($status);

        expect($color)->toBeArray()
            ->and(array_keys($color))->toBe([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]);
    });

    it('ignores the status name when a hex color is stored', function () {
        $project = progressProject();
        $named = progressStatus($project, 'Done', false, 1, '#EF4444');
        $custom = progressStatus($project, 'Menunggu Verifikasi', false, 2, '#EF4444');

        $service = app(\App\Services\ProjectProgressService::class);

        expect($service->badgeColor($named))->toBe($service->badgeColor($custom));
    });

    it('falls back to the name map when no usable color is stored', function () {
        $project = progressProject();
        $done = progressStatus($project, 'Done', true, 1, '');
        $inProgress = progressStatus($project, 'In Progress', false, 2, '');

        $service = app(\App\Services\ProjectProgressService::class);

        expect($service->badgeColor($done))->toBe('success')
            ->and($service->badgeColor($inProgress))->toBe('info');
    });

    it('falls back to gray for unknown names without a color', function () {
        $project = progressProject();
        $status = progressStatus($project, 'Menunggu Verifikasi Pimpinan', false, 1, '');

        expect(app(\App\Services\ProjectProgressService::class)->badgeColor($status))->toBe('gray');
    });

    it('returns gray when there is no status at all', function () {
        expect(app(\App\Services\ProjectProgressService::class)->badgeColor(null))->toBe('gray');
    });
});

describe('ProjectProgressService - timelineStatus', function () {
    afterEach(function () {
        Carbon::setTestNow();
    });

    it('marks a project that has not started yet', function () {
        Carbon::setTestNow('2026-03-01');
        $project = progressTimelineProject('2026-04-01', '2026-05-01');

        $timeline = app(\App\Services\ProjectProgressService::class)->timelineStatus($project);

        expect($timeline['status'])->toBe('Not Started')
            ->and($timeline['color'])->toBe('#6b7280')
            ->and($timeline['is_not_started'])->toBeTrue()
            ->and($timeline['is_overdue'])->toBeFalse()
            ->and($timeline['progress'])->toBe(0.0);
    });

    it('marks an overdue project after the end date', function () {
        Carbon::setTestNow('2026-06-01');
        $project = progressTimelineProject('2026-01-01', '2026-03-01');

        $timeline = app(\App\Services\ProjectProgressService::class)->timelineStatus($project);

        expect($timeline['status'])->toBe('Overdue')
            ->and($timeline['color'])->toBe('#ef4444')
            ->and($timeline['is_overdue'])->toBeTrue()
            ->and($timeline['is_not_started'])->toBeFalse();
    });

    it('marks an approaching deadline when time is running low', function () {
        Carbon::setTestNow('2026-12-05');
        $project = progressTimelineProject('2026-12-01', '2026-12-10');

        $timeline = app(\App\Services\ProjectProgressService::class)->timelineStatus($project);

        expect($timeline['status'])->toBe('Approaching Deadline')
            ->and($timeline['color'])->toBe('#f59e0b');
    });

    it('marks a nearly complete project near the end of its span', function () {
        Carbon::setTestNow('2026-11-15');
        $project = progressTimelineProject('2026-01-01', '2026-12-31');

        $timeline = app(\App\Services\ProjectProgressService::class)->timelineStatus($project);

        expect($timeline['status'])->toBe('Nearly Complete')
            ->and($timeline['color'])->toBe('#10b981');
    });

    it('falls back to in progress', function () {
        Carbon::setTestNow('2026-02-15');
        $project = progressTimelineProject('2026-01-01', '2026-12-31');

        $timeline = app(\App\Services\ProjectProgressService::class)->timelineStatus($project);

        expect($timeline['status'])->toBe('In Progress')
            ->and($timeline['color'])->toBe('#3b82f6');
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
