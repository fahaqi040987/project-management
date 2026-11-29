<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TicketComment;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class TicketCommentPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('view_any_ticket::comment');
    }

    public function view(AuthUser $authUser, TicketComment $ticketComment): bool
    {
        if (! $authUser->can('view_ticket::comment')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticketComment->ticket->project->members()->where('users.id', $authUser->id)->exists();
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('create_ticket::comment');
    }

    public function update(AuthUser $authUser, TicketComment $ticketComment): bool
    {
        if (! $authUser->can('update_ticket::comment')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticketComment->user_id === $authUser->id;
    }

    public function delete(AuthUser $authUser, TicketComment $ticketComment): bool
    {
        if (! $authUser->can('delete_ticket::comment')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticketComment->user_id === $authUser->id;
    }

    public function restore(AuthUser $authUser, TicketComment $ticketComment): bool
    {
        if (! $authUser->can('restore_ticket::comment')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticketComment->user_id === $authUser->id;
    }

    public function forceDelete(AuthUser $authUser, TicketComment $ticketComment): bool
    {
        if (! $authUser->can('force_delete_ticket::comment')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticketComment->user_id === $authUser->id;
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('force_delete_any_ticket::comment');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('restore_any_ticket::comment');
    }

    public function replicate(AuthUser $authUser, TicketComment $ticketComment): bool
    {
        if (! $authUser->can('replicate_ticket::comment')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticketComment->user_id === $authUser->id;
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('reorder_ticket::comment');
    }
}
