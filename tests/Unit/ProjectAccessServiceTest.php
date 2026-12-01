<?php

declare(strict_types=1);

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\ProjectAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function projectAccessService(): ProjectAccessService
{
    return app(ProjectAccessService::class);
}

function projectAccessUser(): User
{
    return User::factory()->create();
}

function projectAccessAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin']));

    return $user;
}

function projectAccessProject(string $name, ?string $prefix = null, ?string $pinnedDate = null): Project
{
    return Project::create([
        'name' => $name,
        'ticket_prefix' => $prefix ?? strtoupper(substr($name, 0, 3)),
        'pinned_date' => $pinnedDate,
    ]);
}

function projectTicketIn(Project $project): Ticket
{
    $status = TicketStatus::create([
        'project_id' => $project->id,
        'name' => 'To Do',
        'sort_order' => 1,
        'color' => '#6B7280',
        'is_completed' => false,
    ]);

    return Ticket::create([
        'project_id' => $project->id,
        'ticket_status_id' => $status->id,
        'name' => 'Scoped Ticket',
    ]);
}

beforeEach(function () {
    Role::firstOrCreate(['name' => 'super_admin']);
});

describe('ProjectAccessService - membership', function () {
    it('reports membership by model and by id', function () {
        $user = projectAccessUser();
        $project = projectAccessProject('Alpha');
        $project->members()->attach($user->id);

        expect(projectAccessService()->isMember($project, $user))->toBeTrue()
            ->and(projectAccessService()->isMemberId($project, $user->id))->toBeTrue()
            ->and(projectAccessService()->isMember($project, projectAccessUser()))->toBeFalse();
    });

    it('lets super admins access any project and members access theirs', function () {
        $admin = projectAccessAdmin();
        $member = projectAccessUser();
        $outsider = projectAccessUser();
        $project = projectAccessProject('Beta');
        $project->members()->attach($member->id);

        expect(projectAccessService()->canAccess($admin, $project))->toBeTrue()
            ->and(projectAccessService()->canAccess($member, $project))->toBeTrue()
            ->and(projectAccessService()->canAccess($outsider, $project))->toBeFalse();
    });
});

describe('ProjectAccessService - queries', function () {
    it('scopes the query to member projects only', function () {
        $user = projectAccessUser();
        $mine = projectAccessProject('Mine');
        $mine->members()->attach($user->id);
        projectAccessProject('Theirs');

        $ids = projectAccessService()->scopeAccessible(Project::query(), $user)->pluck('id')->all();

        expect($ids)->toBe([$mine->id]);
    });

    it('returns every project for super admins', function () {
        $admin = projectAccessAdmin();
        projectAccessProject('One');
        projectAccessProject('Two');

        expect(projectAccessService()->scopeAccessible(Project::query(), $admin)->count())->toBe(2);
    });

    it('returns nothing when there is no authenticated user', function () {
        projectAccessProject('Hidden');

        expect(projectAccessService()->scopeAccessible(Project::query(), null)->count())->toBe(0);
    });

    it('orders accessible projects by pinned date then name', function () {
        $user = projectAccessUser();
        $unpinnedB = projectAccessProject('Bravo');
        $pinnedNewer = projectAccessProject('Zulu', null, '2026-05-01 10:00:00');
        $pinnedOlder = projectAccessProject('Yankee', null, '2026-01-01 10:00:00');
        $unpinnedA = projectAccessProject('Alpha');

        foreach ([$unpinnedB, $pinnedNewer, $pinnedOlder, $unpinnedA] as $project) {
            $project->members()->attach($user->id);
        }

        expect(projectAccessService()->accessibleForUser($user)->pluck('name')->all())
            ->toBe(['Zulu', 'Yankee', 'Alpha', 'Bravo']);
    });

    it('filters projects by name or prefix, case insensitively', function () {
        $projects = collect([
            projectAccessProject('Website Redesign', 'WEB'),
            projectAccessProject('Mobile App', 'MOB'),
        ]);

        expect(projectAccessService()->filterBySearch($projects, 'redesign')->pluck('name')->all())
            ->toBe(['Website Redesign'])
            ->and(projectAccessService()->filterBySearch($projects, 'MOB')->pluck('name')->all())
            ->toBe(['Mobile App'])
            ->and(projectAccessService()->filterBySearch($projects, '')->count())->toBe(2)
            ->and(projectAccessService()->filterBySearch($projects, 'nothing')->count())->toBe(0);
    });
});

describe('ProjectAccessService - assignable users', function () {
    it('lists users assigned to the project tickets ordered by name', function () {
        $project = projectAccessProject('Board');
        $other = projectAccessProject('Other');

        $zoe = projectAccessUser();
        $zoe->update(['name' => 'Zoe']);
        $adam = projectAccessUser();
        $adam->update(['name' => 'Adam']);

        $ticket = projectTicketIn($project);
        $ticket->assignees()->attach([$zoe->id, $adam->id]);

        $foreignTicket = projectTicketIn($other);
        $foreignTicket->assignees()->attach(projectAccessUser()->id);

        expect(projectAccessService()->assignableUsers($project)->pluck('name')->all())
            ->toBe(['Adam', 'Zoe']);
    });

    it('returns an empty collection when the project has no assigned tickets', function () {
        $project = projectAccessProject('Empty');

        expect(projectAccessService()->assignableUsers($project))->toBeEmpty();
    });
});

describe('ProjectResource - query scoping', function () {
    it('scopes the resource query to member projects for regular users', function () {
        $user = projectAccessUser();
        $this->actingAs($user);

        $mine = projectAccessProject('Mine');
        $mine->members()->attach($user->id);
        projectAccessProject('Theirs');

        expect(ProjectResource::getEloquentQuery()->pluck('id')->all())->toBe([$mine->id]);
    });

    it('returns every project for super admins', function () {
        $this->actingAs(projectAccessAdmin());

        projectAccessProject('One');
        projectAccessProject('Two');

        expect(ProjectResource::getEloquentQuery()->count())->toBe(2);
    });
});
