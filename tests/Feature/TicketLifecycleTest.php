<?php

declare(strict_types=1);

use App\Events\ProjectMemberAttached;
use App\Events\ProjectMemberDetached;
use App\Mail\ProjectAssignmentNotification;
use App\Models\Notification;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\TicketHistory;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function lifecycleProject(): Project
{
    return Project::create([
        'name' => 'Lifecycle Project',
        'ticket_prefix' => 'LCY',
    ]);
}

function lifecycleStatus(Project $project, string $name, bool $completed = false, int $sort = 1): TicketStatus
{
    return TicketStatus::create([
        'project_id' => $project->id,
        'name' => $name,
        'sort_order' => $sort,
        'color' => '#6B7280',
        'is_completed' => $completed,
    ]);
}

function lifecycleUser(): User
{
    return User::factory()->create();
}

describe('Ticket creation via booted hooks', function () {
    it('generates uuid with project prefix and random suffix on create', function () {
        $project = lifecycleProject();

        $ticket = Ticket::create([
            'project_id' => $project->id,
            'ticket_status_id' => lifecycleStatus($project, 'To Do')->id,
            'name' => 'First Ticket',
        ]);

        expect($ticket->uuid)->toMatch('/^LCY-[A-Z0-9]{6}$/');
    });

    it('does not overwrite uuid when explicitly provided', function () {
        $project = lifecycleProject();

        $ticket = Ticket::create([
            'project_id' => $project->id,
            'ticket_status_id' => lifecycleStatus($project, 'To Do')->id,
            'name' => 'Second Ticket',
            'uuid' => 'LCY-EXPLICIT',
        ]);

        expect($ticket->uuid)->toBe('LCY-EXPLICIT');
    });

    it('auto-sets created_by to the authenticated user', function () {
        $actor = lifecycleUser();
        $this->actingAs($actor);

        $project = lifecycleProject();

        $ticket = Ticket::create([
            'project_id' => $project->id,
            'ticket_status_id' => lifecycleStatus($project, 'To Do')->id,
            'name' => 'Third Ticket',
        ]);

        expect($ticket->created_by)->toBe($actor->id);
    });

    it('keeps explicit created_by untouched', function () {
        $actor = lifecycleUser();
        $this->actingAs($actor);
        $other = lifecycleUser();

        $project = lifecycleProject();

        $ticket = Ticket::create([
            'project_id' => $project->id,
            'ticket_status_id' => lifecycleStatus($project, 'To Do')->id,
            'name' => 'Fourth Ticket',
            'created_by' => $other->id,
        ]);

        expect($ticket->created_by)->toBe($other->id);
    });
});

describe('TicketHistory recording on status change', function () {
    it('records history when ticket_status_id changes', function () {
        $actor = lifecycleUser();
        $this->actingAs($actor);

        $project = lifecycleProject();
        $todo = lifecycleStatus($project, 'To Do', false, 1);
        $doing = lifecycleStatus($project, 'In Progress', false, 2);

        $ticket = Ticket::create([
            'project_id' => $project->id,
            'ticket_status_id' => $todo->id,
            'name' => 'History Ticket',
        ]);

        $ticket->update(['ticket_status_id' => $doing->id]);

        $history = TicketHistory::query()->where('ticket_id', $ticket->id)->get();

        expect($history)->toHaveCount(1)
            ->and($history->first()->ticket_status_id)->toBe($doing->id)
            ->and($history->first()->user_id)->toBe($actor->id);
    });

    it('does not record history when other fields change', function () {
        $actor = lifecycleUser();
        $this->actingAs($actor);

        $project = lifecycleProject();
        $ticket = Ticket::create([
            'project_id' => $project->id,
            'ticket_status_id' => lifecycleStatus($project, 'To Do')->id,
            'name' => 'No History Ticket',
        ]);

        $ticket->update(['name' => 'Renamed Ticket']);

        expect(TicketHistory::query()->where('ticket_id', $ticket->id)->count())->toBe(0);
    });

    it('records one history entry per status transition', function () {
        $actor = lifecycleUser();
        $this->actingAs($actor);

        $project = lifecycleProject();
        $todo = lifecycleStatus($project, 'To Do', false, 1);
        $doing = lifecycleStatus($project, 'In Progress', false, 2);
        $done = lifecycleStatus($project, 'Done', true, 3);

        $ticket = Ticket::create([
            'project_id' => $project->id,
            'ticket_status_id' => $todo->id,
            'name' => 'Multi Move Ticket',
        ]);

        $ticket->update(['ticket_status_id' => $doing->id]);
        $ticket->update(['ticket_status_id' => $done->id]);

        expect(TicketHistory::query()->where('ticket_id', $ticket->id)->count())->toBe(2);
    });
});

describe('Comment notifications via TicketCommentObserver', function () {
    function commentContext(): array
    {
        $creator = lifecycleUser();
        $assignee = lifecycleUser();
        $project = lifecycleProject();

        $ticket = Ticket::create([
            'project_id' => $project->id,
            'ticket_status_id' => lifecycleStatus($project, 'To Do')->id,
            'name' => 'Commented Ticket',
            'created_by' => $creator->id,
        ]);
        $ticket->assignees()->attach($assignee->id);

        return [$creator, $assignee, $ticket];
    }

    it('notifies creator and assignees but not the commenter', function () {
        [$creator, $assignee, $ticket] = commentContext();
        $actor = lifecycleUser();

        $comment = TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $actor->id,
            'comment' => 'Working on this now',
        ]);

        $notifications = Notification::query()->where('type', 'comment_added')->get();

        expect($notifications)->toHaveCount(2)
            ->and($notifications->pluck('user_id')->sort()->values()->all())->toBe([$creator->id, $assignee->id])
            ->and($comment->exists)->toBeTrue();
    });

    it('stores rich data payload on comment notifications', function () {
        [$creator, $assignee, $ticket] = commentContext();
        $actor = lifecycleUser();

        TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $actor->id,
            'comment' => 'Payload check',
        ]);

        $notification = Notification::query()
            ->where('type', 'comment_added')
            ->where('user_id', $creator->id)
            ->first();

        expect($notification->read_at)->toBeNull()
            ->and($notification->data['ticket_id'])->toBe($ticket->id)
            ->and($notification->data['commenter_id'])->toBe($actor->id)
            ->and($notification->data['commenter_name'])->toBe($actor->name)
            ->and($notification->message)->toContain($ticket->name);
    });

    it('sends only one notification per unique recipient', function () {
        $project = lifecycleProject();
        $bob = lifecycleUser();
        $carol = lifecycleUser();

        $ticket = Ticket::create([
            'project_id' => $project->id,
            'ticket_status_id' => lifecycleStatus($project, 'To Do')->id,
            'name' => 'Unique Recipients Ticket',
            'created_by' => $bob->id,
        ]);
        $ticket->assignees()->attach($bob->id);

        $bobComment = TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $bob->id,
            'comment' => 'Bob was here',
        ]);

        TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $carol->id,
            'comment' => 'Carol joins',
        ]);

        $bobNotifications = Notification::query()
            ->where('type', 'comment_added')
            ->where('user_id', $bob->id)
            ->count();

        expect($bobNotifications)->toBe(1);
    });

    it('does not notify anyone when the ticket creator comments', function () {
        [$creator, $assignee, $ticket] = commentContext();

        TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $creator->id,
            'comment' => 'Creator note',
        ]);

        expect(Notification::query()->where('type', 'comment_added')->count())->toBe(1)
            ->and(Notification::query()->where('type', 'comment_added')->first()->user_id)->toBe($assignee->id);
    });

    it('notifies comment_updated when comment content changes', function () {
        [$creator, $assignee, $ticket] = commentContext();
        $actor = lifecycleUser();

        $comment = TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $actor->id,
            'comment' => 'Original text',
        ]);

        $before = Notification::query()->where('type', 'comment_updated')->count();

        $comment->update(['comment' => 'Edited text']);

        expect(Notification::query()->where('type', 'comment_updated')->count())->toBe($before + 2)
            ->and(Notification::query()->where('type', 'comment_updated')->first()->message)->toContain($ticket->name);
    });

    it('does not notify comment_updated when comment content is unchanged', function () {
        [$creator, $assignee, $ticket] = commentContext();
        $actor = lifecycleUser();

        $comment = TicketComment::create([
            'ticket_id' => $ticket->id,
            'user_id' => $actor->id,
            'comment' => 'Same text',
        ]);

        $comment->touch();

        expect(Notification::query()->where('type', 'comment_updated')->count())->toBe(0);
    });
});

describe('Project member notifications via events', function () {
    it('creates in-app notification and sends mail when member attached', function () {
        Mail::fake();

        $admin = lifecycleUser();
        $this->actingAs($admin);
        $member = lifecycleUser();
        $project = lifecycleProject();

        ProjectMemberAttached::dispatch($project, $member, $admin);

        $notifications = Notification::query()
            ->where('type', 'project_assigned')
            ->where('user_id', $member->id)
            ->get();

        expect($notifications)->toHaveCount(1);

        $notification = $notifications->first();

        expect($notification)->not->toBeNull()
            ->and($notification->title)->toBe('Added to Project')
            ->and($notification->data['project_id'])->toBe($project->id)
            ->and($notification->data['assigned_by_id'])->toBe($admin->id)
            ->and($notification->message)->toContain($project->name)
            ->and($notification->message)->toContain($admin->name);

        Mail::assertQueued(ProjectAssignmentNotification::class, 1);
    });

    it('creates removal notification when member detached', function () {
        Mail::fake();

        $admin = lifecycleUser();
        $this->actingAs($admin);
        $member = lifecycleUser();
        $project = lifecycleProject();
        $project->members()->attach($member->id);

        ProjectMemberDetached::dispatch($project, $member, $admin);

        $notification = Notification::query()
            ->where('type', 'project_removed')
            ->where('user_id', $member->id)
            ->first();

        expect($notification)->not->toBeNull()
            ->and($notification->title)->toBe('Removed from Project')
            ->and($notification->data['project_id'])->toBe($project->id)
            ->and($notification->data['removed_by_id'])->toBe($admin->id)
            ->and($notification->message)->toContain($project->name);

        Mail::assertNothingQueued();
    });

    it('does not dispatch listener side effects without auth context', function () {
        Mail::fake();

        $member = lifecycleUser();
        $project = lifecycleProject();

        $project->members()->attach($member->id);
        $project->members()->detach($member->id);

        expect(Notification::query()->where('type', 'project_removed')->count())->toBe(0);
    });
});
