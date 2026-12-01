<?php

use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function grantPermissions(User $user, array $permissions): void
{
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission]);
        $user->givePermissionTo($permission);
    }
}

function makeSuperAdmin(array $permissions): User
{
    $role = Role::firstOrCreate(['name' => 'super_admin']);
    $user = User::factory()->create();
    $user->assignRole($role);
    grantPermissions($user, $permissions);

    return $user;
}

function makeProject(): Project
{
    return Project::create([
        'name' => 'Secret Project',
        'ticket_prefix' => 'SEC',
    ]);
}

function makeTicket(Project $project, ?User $creator = null, array $assignees = []): Ticket
{
    $status = TicketStatus::create([
        'project_id' => $project->id,
        'name' => 'To Do',
        'sort_order' => 1,
        'color' => '#6B7280',
        'is_completed' => false,
    ]);

    $ticket = Ticket::create([
        'project_id' => $project->id,
        'ticket_status_id' => $status->id,
        'name' => 'Ticket',
        'created_by' => $creator?->id,
    ]);

    if (! empty($assignees)) {
        $ticket->assignees()->attach(collect($assignees)->pluck('id'));
    }

    return $ticket;
}

function attachMember(Project $project, User $user): void
{
    $project->members()->attach($user->id);
}

/*
 * TicketPolicy
 */

it('blocks a non-member from viewing a ticket they have no relation to', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['view_ticket']);

    $project = makeProject();
    $ticket = makeTicket($project);

    expect($user->can('view', $ticket))->toBeFalse();
});

it('allows a project member to view a ticket', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['view_ticket']);

    $project = makeProject();
    attachMember($project, $user);
    $ticket = makeTicket($project);

    expect($user->can('view', $ticket))->toBeTrue();
});

it('allows an assignee to view a ticket', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['view_ticket']);

    $project = makeProject();
    $ticket = makeTicket($project, null, [$user]);

    expect($user->can('view', $ticket))->toBeTrue();
});

it('allows the ticket creator to view a ticket', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['view_ticket']);

    $project = makeProject();
    $ticket = makeTicket($project, $user);

    expect($user->can('view', $ticket))->toBeTrue();
});

it('blocks a project member from updating a ticket they did not create and are not assigned to', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['update_ticket']);

    $project = makeProject();
    attachMember($project, $user);
    $ticket = makeTicket($project);

    expect($user->can('update', $ticket))->toBeFalse();
});

it('allows an assignee to update a ticket', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['update_ticket']);

    $project = makeProject();
    $ticket = makeTicket($project, null, [$user]);

    expect($user->can('update', $ticket))->toBeTrue();
});

it('denies access when the user lacks the underlying permission', function () {
    $user = User::factory()->create();

    $project = makeProject();
    attachMember($project, $user);
    $ticket = makeTicket($project, null, [$user]);

    expect($user->can('view', $ticket))->toBeFalse()
        ->and($user->can('update', $ticket))->toBeFalse();
});

it('allows a super admin to update any ticket', function () {
    $admin = makeSuperAdmin(['update_ticket']);

    $project = makeProject();
    $ticket = makeTicket($project);

    expect($admin->can('update', $ticket))->toBeTrue();
});

/*
 * ProjectPolicy
 */

it('blocks a non-member from viewing a project', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['view_project']);

    $project = makeProject();

    expect($user->can('view', $project))->toBeFalse();
});

it('allows a member to update their project', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['update_project']);

    $project = makeProject();
    attachMember($project, $user);

    expect($user->can('update', $project))->toBeTrue();
});

it('blocks a non-member from updating a project', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['update_project']);

    $project = makeProject();

    expect($user->can('update', $project))->toBeFalse();
});

/*
 * TicketCommentPolicy
 */

it('blocks a non-owner from updating a comment', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['update_ticket::comment']);

    $owner = User::factory()->create();
    $project = makeProject();
    $ticket = makeTicket($project);
    $comment = TicketComment::create([
        'ticket_id' => $ticket->id,
        'user_id' => $owner->id,
        'comment' => 'Original',
    ]);

    expect($user->can('update', $comment))->toBeFalse();
});

it('allows the comment owner to update a comment', function () {
    $owner = User::factory()->create();
    grantPermissions($owner, ['update_ticket::comment']);

    $project = makeProject();
    $ticket = makeTicket($project);
    $comment = TicketComment::create([
        'ticket_id' => $ticket->id,
        'user_id' => $owner->id,
        'comment' => 'Original',
    ]);

    expect($owner->can('update', $comment))->toBeTrue();
});

/*
 * ProjectBoard page (IDOR via URL)
 */

it('returns 403 when a non-member opens the board of another project', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['view_ticket']);

    $project = makeProject();

    $this->actingAs($user)
        ->get('/admin/project-board/'.$project->id)
        ->assertForbidden();
});

it('allows a member to open the board of their project', function () {
    $this->withoutVite();
    $user = User::factory()->create();
    grantPermissions($user, ['view_ticket', 'view_project']);

    $project = makeProject();
    attachMember($project, $user);

    $this->actingAs($user)
        ->get('/admin/project-board/'.$project->id)
        ->assertOk();
});

/*
 * Policy gaps: replicate, super admin bypass, project deletion
 */

it('allows a project member to replicate a ticket', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['replicate_ticket']);

    $project = makeProject();
    attachMember($project, $user);
    $ticket = makeTicket($project);

    expect($user->can('replicate', $ticket))->toBeTrue();
});

it('blocks an outsider from replicating a ticket', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['replicate_ticket']);

    $project = makeProject();
    $ticket = makeTicket($project);

    expect($user->can('replicate', $ticket))->toBeFalse();
});

it('lets a super admin view and delete any ticket', function () {
    $admin = makeSuperAdmin(['view_ticket', 'delete_ticket']);

    $project = makeProject();
    $ticket = makeTicket($project);

    expect($admin->can('view', $ticket))->toBeTrue()
        ->and($admin->can('delete', $ticket))->toBeTrue();
});

it('allows a member to delete their own project', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['delete_project']);

    $project = makeProject();
    attachMember($project, $user);

    expect($user->can('delete', $project))->toBeTrue();
});

it('blocks a non-member from deleting a project', function () {
    $user = User::factory()->create();
    grantPermissions($user, ['delete_project']);

    $project = makeProject();

    expect($user->can('delete', $project))->toBeFalse();
});
