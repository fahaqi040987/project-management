<?php

namespace App\Services;

use App\Mail\ProjectAssignmentNotification;
use App\Models\Notification;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;

class NotificationService
{
    public function notifyCommentAdded(TicketComment $comment): void
    {
        $ticket = $comment->ticket;
        $commenter = $comment->user;

        foreach ($this->getUsersToNotifyForComment($ticket, $commenter) as $user) {
            $this->persist(
                userId: $user->id,
                type: 'comment_added',
                title: 'New Comment on Ticket',
                message: "{$commenter->name} added a comment on ticket {$ticket->name}",
                data: [
                    'ticket_id' => $ticket->id,
                    'comment_id' => $comment->id,
                    'commenter_id' => $commenter->id,
                    'commenter_name' => $commenter->name,
                ],
            );
        }
    }

    public function notifyCommentUpdated(TicketComment $comment): void
    {
        $ticket = $comment->ticket;
        $commenter = $comment->user;

        foreach ($this->getUsersToNotifyForComment($ticket, $commenter) as $user) {
            $this->persist(
                userId: $user->id,
                type: 'comment_updated',
                title: 'Comment Updated',
                message: "{$commenter->name} updated a comment on ticket {$ticket->name}",
                data: [
                    'ticket_id' => $ticket->id,
                    'comment_id' => $comment->id,
                    'commenter_id' => $commenter->id,
                    'commenter_name' => $commenter->name,
                ],
            );
        }
    }

    private function getUsersToNotifyForComment(Ticket $ticket, User $commenter): Collection
    {
        $usersToNotify = collect();

        if ($ticket->creator && $ticket->creator->id !== $commenter->id) {
            $usersToNotify->push($ticket->creator);
        }

        $assignedUsers = $ticket->assignees()->where('users.id', '!=', $commenter->id)->get();
        $usersToNotify = $usersToNotify->merge($assignedUsers);

        $commenters = $ticket->comments()
            ->with('user')
            ->where('user_id', '!=', $commenter->id)
            ->get()
            ->pluck('user')
            ->unique('id');
        $usersToNotify = $usersToNotify->merge($commenters);

        return $usersToNotify->unique('id');
    }

    private function persist(int $userId, string $type, string $title, string $message, array $data): Notification
    {
        return Notification::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
        ]);
    }

    public function markAsRead(int $notificationId, int $userId): bool
    {
        $notification = Notification::forUser($userId)->where('id', $notificationId)->first();

        if ($notification) {
            $notification->markAsRead();

            return true;
        }

        return false;
    }

    public function markAllAsRead(int $userId): void
    {
        Notification::forUser($userId)
            ->unread()
            ->update(['read_at' => now()]);
    }

    public function notifyProjectAssignment(Project $project, User $assignedUser, User $assignedBy): void
    {
        try {
            $this->persist(
                userId: $assignedUser->id,
                type: 'project_assigned',
                title: 'Added to Project',
                message: "You have been added to project '{$project->name}' by {$assignedBy->name}",
                data: [
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'assigned_by_id' => $assignedBy->id,
                    'assigned_by_name' => $assignedBy->name,
                ],
            );
        } catch (Exception $e) {
            Log::error('Failed to create in-app notification: '.$e->getMessage(), [
                'project_id' => $project->id,
                'user_id' => $assignedUser->id,
            ]);
        }

        try {
            $mail = new ProjectAssignmentNotification($project, $assignedUser, $assignedBy);
            Mail::to($assignedUser->email)->send($mail);
        } catch (Exception $e) {
            // Log error but don't fail the assignment
            Log::error('Failed to send project assignment email: '.$e->getMessage(), [
                'project_id' => $project->id,
                'user_id' => $assignedUser->id,
                'assigned_by_id' => $assignedBy->id,
                'to_email' => $assignedUser->email,
            ]);
        }
    }

    public function notifyProjectRemoval(Project $project, User $removedUser, User $removedBy): void
    {
        $this->persist(
            userId: $removedUser->id,
            type: 'project_removed',
            title: 'Removed from Project',
            message: "You have been removed from project '{$project->name}' by {$removedBy->name}",
            data: [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'removed_by_id' => $removedBy->id,
                'removed_by_name' => $removedBy->name,
            ],
        );
    }

    /**
     * Beri tahu seluruh admin bahwa ada pendaftar baru yang menunggu verifikasi.
     */
    public function notifyNewUserRegistration(User $registeredUser): void
    {
        try {
            $adminRoles = array_values(array_filter(
                ['super_admin', 'admin'],
                fn (string $role): bool => Role::query()->where('name', $role)->exists(),
            ));

            if ($adminRoles === []) {
                return;
            }

            $admins = User::role($adminRoles)->get();

            foreach ($admins as $admin) {
                $this->persist(
                    userId: $admin->id,
                    type: 'user_registered',
                    title: 'Pendaftar Baru',
                    message: "{$registeredUser->name} ({$registeredUser->email}) mendaftar dan menunggu verifikasi email",
                    data: [
                        'registered_user_id' => $registeredUser->id,
                        'registered_user_name' => $registeredUser->name,
                        'registered_user_email' => $registeredUser->email,
                    ],
                );
            }
        } catch (Exception $e) {
            Log::error('Failed to notify admins about new registration: '.$e->getMessage(), [
                'user_id' => $registeredUser->id,
            ]);
        }
    }
}
