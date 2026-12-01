<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\TicketAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function ticketAccessService(): TicketAccessService
{
    return app(TicketAccessService::class);
}

function ticketAccessUser(): User
{
    return User::factory()->create();
}

function ticketAccessAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));

    return $user;
}

function ticketAccessProject(string $name = 'Access Project'): Project
{
    return Project::create([
        'name' => $name,
        'ticket_prefix' => 'ACC',
    ]);
}

function ticketAccessTicket(Project $project, ?User $creator = null, array $assignees = []): Ticket
{
    $status = $project->ticketStatuses()->first() ?? TicketStatus::create([
        'project_id' => $project->id,
        'name' => 'To Do',
        'sort_order' => 1,
        'color' => '#6B7280',
        'is_completed' => false,
    ]);

    $ticket = Ticket::create([
        'project_id' => $project->id,
        'ticket_status_id' => $status->id,
        'name' => 'Access Ticket',
        'created_by' => $creator?->id,
    ]);

    if ($assignees) {
        $ticket->assignees()->attach(collect($assignees)->pluck('id'));
    }

    return $ticket;
}

beforeEach(function () {
    Role::firstOrCreate(['name' => 'super_admin']);
});

describe('TicketAccessService - relations', function () {
    it('detects the creator, participants and project stakeholders', function () {
        $creator = ticketAccessUser();
        $assignee = ticketAccessUser();
        $member = ticketAccessUser();
        $outsider = ticketAccessUser();

        $project = ticketAccessProject();
        $project->members()->attach($member->id);
        $ticket = ticketAccessTicket($project, $creator, [$assignee]);

        $service = ticketAccessService();

        expect($service->isCreator($ticket, $creator))->toBeTrue()
            ->and($service->isCreator($ticket, $assignee))->toBeFalse()
            ->and($service->isParticipant($ticket, $creator))->toBeTrue()
            ->and($service->isParticipant($ticket, $assignee))->toBeTrue()
            ->and($service->isParticipant($ticket, $member))->toBeFalse()
            ->and($service->isProjectStakeholder($ticket, $member))->toBeTrue()
            ->and($service->isProjectStakeholder($ticket, $assignee))->toBeTrue()
            ->and($service->isProjectStakeholder($ticket, $outsider))->toBeFalse();
    });
});

describe('TicketAccessService - authorize', function () {
    it('gives creators full access', function () {
        $creator = ticketAccessUser();
        $ticket = ticketAccessTicket(ticketAccessProject(), $creator);

        foreach (['view', 'replicate', 'update', 'delete', 'restore', 'forceDelete'] as $ability) {
            expect(ticketAccessService()->authorize($creator, $ticket, $ability))->toBeTrue();
        }
    });

    it('limits assignees to view, replicate and update', function () {
        $assignee = ticketAccessUser();
        $ticket = ticketAccessTicket(ticketAccessProject(), null, [$assignee]);

        expect(ticketAccessService()->authorize($assignee, $ticket, 'view'))->toBeTrue()
            ->and(ticketAccessService()->authorize($assignee, $ticket, 'replicate'))->toBeTrue()
            ->and(ticketAccessService()->authorize($assignee, $ticket, 'update'))->toBeTrue()
            ->and(ticketAccessService()->authorize($assignee, $ticket, 'delete'))->toBeFalse()
            ->and(ticketAccessService()->authorize($assignee, $ticket, 'restore'))->toBeFalse()
            ->and(ticketAccessService()->authorize($assignee, $ticket, 'forceDelete'))->toBeFalse();
    });

    it('limits project members to viewing', function () {
        $member = ticketAccessUser();
        $project = ticketAccessProject();
        $project->members()->attach($member->id);
        $ticket = ticketAccessTicket($project);

        expect(ticketAccessService()->authorize($member, $ticket, 'view'))->toBeTrue()
            ->and(ticketAccessService()->authorize($member, $ticket, 'replicate'))->toBeTrue()
            ->and(ticketAccessService()->authorize($member, $ticket, 'update'))->toBeFalse()
            ->and(ticketAccessService()->authorize($member, $ticket, 'delete'))->toBeFalse();
    });

    it('denies outsiders and unknown abilities', function () {
        $outsider = ticketAccessUser();
        $ticket = ticketAccessTicket(ticketAccessProject());

        expect(ticketAccessService()->authorize($outsider, $ticket, 'view'))->toBeFalse()
            ->and(ticketAccessService()->authorize($outsider, $ticket, 'update'))->toBeFalse()
            ->and(ticketAccessService()->authorize($outsider, $ticket, 'some_unknown_ability'))->toBeFalse();
    });

    it('lets super admins bypass every ability', function () {
        $admin = ticketAccessAdmin();
        $ticket = ticketAccessTicket(ticketAccessProject());

        expect(ticketAccessService()->superAdminBypasses($admin))->toBeTrue();

        foreach (['view', 'update', 'delete', 'restore', 'forceDelete', 'replicate'] as $ability) {
            expect(ticketAccessService()->authorize($admin, $ticket, $ability))->toBeTrue();
        }
    });
});

describe('TicketAccessService - scopeVisibleTo', function () {
    it('returns only related tickets for regular users', function () {
        $creator = ticketAccessUser();
        $assignee = ticketAccessUser();
        $member = ticketAccessUser();
        $outsider = ticketAccessUser();

        $project = ticketAccessProject();
        $project->members()->attach($member->id);

        $createdTicket = ticketAccessTicket($project, $creator);
        $assignedTicket = ticketAccessTicket($project, null, [$assignee]);
        $memberTicket = ticketAccessTicket($project);

        $visibleIds = fn (User $user): array => ticketAccessService()
            ->scopeVisibleTo(Ticket::query(), $user)
            ->pluck('id')
            ->sort()
            ->values()
            ->all();

        expect($visibleIds($creator))->toBe([$createdTicket->id])
            ->and($visibleIds($assignee))->toBe([$assignedTicket->id])
            ->and($visibleIds($member))->toBe(collect([$createdTicket->id, $assignedTicket->id, $memberTicket->id])->sort()->values()->all())
            ->and($visibleIds($outsider))->toBe([]);
    });

    it('returns every ticket for super admins', function () {
        $admin = ticketAccessAdmin();
        $project = ticketAccessProject();
        ticketAccessTicket($project);
        ticketAccessTicket($project);

        expect(ticketAccessService()->scopeVisibleTo(Ticket::query(), $admin)->count())->toBe(2);
    });
});
