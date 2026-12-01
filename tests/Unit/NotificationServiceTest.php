<?php

declare(strict_types=1);

use App\Mail\ProjectAssignmentNotification;
use App\Models\Notification;
use App\Models\Notification as UserNotification;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\TicketStatus;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function notificationService(): NotificationService
{
    return app(NotificationService::class);
}

function notificationUser(string $name = 'User'): User
{
    return User::factory()->create(['name' => $name]);
}

function notificationProject(User $owner): Project
{
    return Project::create([
        'name' => 'Notification Project',
        'ticket_prefix' => 'NTC',
    ]);
}

function notificationTicket(Project $project, ?User $creator = null, array $assignees = []): Ticket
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
        'name' => 'Notify Ticket',
        'created_by' => $creator?->id,
    ]);

    if ($assignees) {
        $ticket->assignees()->attach(collect($assignees)->pluck('id'));
    }

    return $ticket;
}

function silentComment(Ticket $ticket, User $user, string $body = 'A comment'): TicketComment
{
    return TicketComment::withoutEvents(fn (): TicketComment => TicketComment::create([
        'ticket_id' => $ticket->id,
        'user_id' => $user->id,
        'comment' => $body,
    ]));
}

describe('NotificationService - comment notifications', function () {
    it('notifies creator, assignees and previous commenters but never the actor', function () {
        $creator = notificationUser('Creator');
        $assignee = notificationUser('Assignee');
        $previousCommenter = notificationUser('Previous');
        $commenter = notificationUser('Commenter');

        $ticket = notificationTicket(notificationProject($creator), $creator, [$assignee]);
        silentComment($ticket, $previousCommenter, 'earlier');

        $comment = silentComment($ticket, $commenter, 'new comment');
        $comment->setRelation('ticket', $ticket);
        $comment->setRelation('user', $commenter);

        notificationService()->notifyCommentAdded($comment);

        $recipients = Notification::query()->pluck('user_id')->sort()->values()->all();

        expect($recipients)->toBe(collect([$creator->id, $assignee->id, $previousCommenter->id])->sort()->values()->all())
            ->and(Notification::query()->where('user_id', $commenter->id)->exists())->toBeFalse();
    });

    it('stores the payload needed by the notification list', function () {
        $creator = notificationUser('Creator');
        $commenter = notificationUser('Commenter');
        $ticket = notificationTicket(notificationProject($creator), $creator);
        $comment = silentComment($ticket, $commenter);
        $comment->setRelation('ticket', $ticket);
        $comment->setRelation('user', $commenter);

        notificationService()->notifyCommentAdded($comment);

        $notification = Notification::query()->where('user_id', $creator->id)->firstOrFail();

        expect($notification->type)->toBe('comment_added')
            ->and($notification->data['ticket_id'])->toBe($ticket->id)
            ->and($notification->data['comment_id'])->toBe($comment->id)
            ->and($notification->data['commenter_id'])->toBe($commenter->id)
            ->and($notification->isUnread())->toBeTrue();
    });

    it('uses the comment_updated type for updates', function () {
        $creator = notificationUser('Creator');
        $commenter = notificationUser('Commenter');
        $ticket = notificationTicket(notificationProject($creator), $creator);
        $comment = silentComment($ticket, $commenter);
        $comment->setRelation('ticket', $ticket);
        $comment->setRelation('user', $commenter);

        notificationService()->notifyCommentUpdated($comment);

        expect(Notification::query()->where('user_id', $creator->id)->value('type'))->toBe('comment_updated');
    });
});

describe('NotificationService - project notifications', function () {
    it('creates an in-app notification and mails the assigned user', function () {
        Mail::fake();

        $assignedBy = notificationUser('Admin');
        $assignedUser = notificationUser('Member');
        $project = notificationProject($assignedBy);

        notificationService()->notifyProjectAssignment($project, $assignedUser, $assignedBy);

        $notification = Notification::query()->where('user_id', $assignedUser->id)->firstOrFail();

        expect($notification->type)->toBe('project_assigned')
            ->and($notification->data['project_id'])->toBe($project->id);

        Mail::assertQueued(ProjectAssignmentNotification::class);
    });

    it('records a removal notification', function () {
        $removedBy = notificationUser('Admin');
        $removedUser = notificationUser('Member');
        $project = notificationProject($removedBy);

        notificationService()->notifyProjectRemoval($project, $removedUser, $removedBy);

        $notification = Notification::query()->where('user_id', $removedUser->id)->firstOrFail();

        expect($notification->type)->toBe('project_removed')
            ->and($notification->data['removed_by_id'])->toBe($removedBy->id);
    });
});

describe('NotificationService - read state', function () {
    it('marks a single notification as read only for its owner', function () {
        $owner = notificationUser('Owner');
        $other = notificationUser('Other');

        $notification = UserNotification::create([
            'user_id' => $owner->id,
            'type' => 'comment_added',
            'title' => 'Title',
            'message' => 'Message',
            'data' => [],
        ]);

        expect(notificationService()->markAsRead($notification->id, $other->id))->toBeFalse()
            ->and($notification->fresh()->isUnread())->toBeTrue()
            ->and(notificationService()->markAsRead($notification->id, $owner->id))->toBeTrue()
            ->and($notification->fresh()->isRead())->toBeTrue();
    });

    it('marks only the unread notifications of that user as read', function () {
        $owner = notificationUser('Owner');
        $other = notificationUser('Other');

        $unread = UserNotification::create([
            'user_id' => $owner->id,
            'type' => 'comment_added',
            'title' => 'Unread',
            'message' => 'Message',
            'data' => [],
        ]);
        $alreadyRead = UserNotification::create([
            'user_id' => $owner->id,
            'type' => 'comment_added',
            'title' => 'Read',
            'message' => 'Message',
            'data' => [],
            'read_at' => now()->subDay(),
        ]);
        $foreign = UserNotification::create([
            'user_id' => $other->id,
            'type' => 'comment_added',
            'title' => 'Foreign',
            'message' => 'Message',
            'data' => [],
        ]);

        notificationService()->markAllAsRead($owner->id);

        expect($unread->fresh()->isRead())->toBeTrue()
            ->and($alreadyRead->fresh()->read_at->timestamp)->toBe(now()->subDay()->timestamp)
            ->and($foreign->fresh()->isUnread())->toBeTrue();
    });
});
