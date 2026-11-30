<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Ticket;
use App\Services\TicketAccessService;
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

        return app(TicketAccessService::class)->authorize($authUser, $ticket, 'view');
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

        return app(TicketAccessService::class)->authorize($authUser, $ticket, 'update');
    }

    public function delete(AuthUser $authUser, Ticket $ticket): bool
    {
        if (! $authUser->can('delete_ticket')) {
            return false;
        }

        return app(TicketAccessService::class)->authorize($authUser, $ticket, 'delete');
    }

    public function restore(AuthUser $authUser, Ticket $ticket): bool
    {
        if (! $authUser->can('restore_ticket')) {
            return false;
        }

        return app(TicketAccessService::class)->authorize($authUser, $ticket, 'restore');
    }

    public function forceDelete(AuthUser $authUser, Ticket $ticket): bool
    {
        if (! $authUser->can('force_delete_ticket')) {
            return false;
        }

        return app(TicketAccessService::class)->authorize($authUser, $ticket, 'forceDelete');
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

        return app(TicketAccessService::class)->authorize($authUser, $ticket, 'replicate');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('reorder_ticket');
    }
}
