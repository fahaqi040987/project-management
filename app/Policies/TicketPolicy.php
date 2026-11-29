<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Ticket;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class TicketPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('view_any_ticket');
    }

    public function view(AuthUser $authUser, Ticket $ticket): bool
    {
        if (! $authUser->can('view_ticket')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticket->created_by === $authUser->id
            || $ticket->assignees()->where('users.id', $authUser->id)->exists()
            || $ticket->project->members()->where('users.id', $authUser->id)->exists();
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('create_ticket');
    }

    public function update(AuthUser $authUser, Ticket $ticket): bool
    {
        if (! $authUser->can('update_ticket')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticket->created_by === $authUser->id
            || $ticket->assignees()->where('users.id', $authUser->id)->exists();
    }

    public function delete(AuthUser $authUser, Ticket $ticket): bool
    {
        if (! $authUser->can('delete_ticket')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticket->created_by === $authUser->id;
    }

    public function restore(AuthUser $authUser, Ticket $ticket): bool
    {
        if (! $authUser->can('restore_ticket')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticket->created_by === $authUser->id;
    }

    public function forceDelete(AuthUser $authUser, Ticket $ticket): bool
    {
        if (! $authUser->can('force_delete_ticket')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticket->created_by === $authUser->id;
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('force_delete_any_ticket');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('restore_any_ticket');
    }

    public function replicate(AuthUser $authUser, Ticket $ticket): bool
    {
        if (! $authUser->can('replicate_ticket')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $ticket->created_by === $authUser->id
            || $ticket->assignees()->where('users.id', $authUser->id)->exists()
            || $ticket->project->members()->where('users.id', $authUser->id)->exists();
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('reorder_ticket');
    }
}
