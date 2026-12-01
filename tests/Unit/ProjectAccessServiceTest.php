<?php

declare(strict_types=1);

use App\Models\Project;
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
