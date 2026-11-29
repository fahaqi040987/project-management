<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class TicketAccessService
{
    public function __construct(
        private readonly ProjectAccessService $projectAccess,
    ) {}

    public function superAdminBypasses(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function isCreator(Ticket $ticket, User $user): bool
    {
        return $ticket->created_by === $user->id;
    }

    public function isParticipant(Ticket $ticket, User $user): bool
    {
        return $this->isCreator($ticket, $user)
            || $ticket->assignees()->where('users.id', $user->id)->exists();
    }

    public function isProjectStakeholder(Ticket $ticket, User $user): bool
    {
        return $this->isParticipant($ticket, $user)
            || $this->projectAccess->isMember($ticket->project, $user);
    }

    public function authorize(User $user, Ticket $ticket, string $ability): bool
    {
        if ($this->superAdminBypasses($user)) {
            return true;
        }

        return match ($ability) {
            'view', 'replicate' => $this->isProjectStakeholder($ticket, $user),
            'update' => $this->isParticipant($ticket, $user),
            'delete', 'restore', 'forceDelete' => $this->isCreator($ticket, $user),
            default => false,
        };
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($this->superAdminBypasses($user)) {
            return $query;
        }

        return $query->where(function (Builder $subQuery) use ($user): void {
            $subQuery->whereHas('assignees', function (Builder $assigneeQuery) use ($user): void {
                $assigneeQuery->where('users.id', $user->id);
            })
                ->orWhere('created_by', $user->id)
                ->orWhereHas('project.members', function (Builder $memberQuery) use ($user): void {
                    $memberQuery->where('users.id', $user->id);
                });
        });
    }
}
