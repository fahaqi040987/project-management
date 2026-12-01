<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ProjectAccessService
{
    public function isMember(Project $project, User $user): bool
    {
        return $this->isMemberId($project, $user->id);
    }

    public function isMemberId(Project $project, int $userId): bool
    {
        return $project->members()->where('users.id', $userId)->exists();
    }

    public function canAccess(User $user, Project $project): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $this->isMember($project, $user);
    }

    public function scopeAccessible(Builder $query, ?User $user): Builder
    {
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->whereHas('members', function (Builder $memberQuery) use ($user): void {
            $memberQuery->where('users.id', $user->id);
        });
    }

    public function accessibleForUser(User $user): Collection
    {
        $query = $user->isSuperAdmin()
            ? Project::query()
            : $user->projects()->getQuery();

        return $query
            ->orderByRaw('pinned_date IS NULL')
            ->orderBy('pinned_date', 'desc')
            ->orderBy('name')
            ->get();
    }

    public function filterBySearch(Collection $projects, string $term): Collection
    {
        if ($term === '') {
            return $projects;
        }

        $needle = strtolower($term);

        return $projects->filter(function (Project $project) use ($needle): bool {
            return str_contains(strtolower($project->name), $needle)
                || str_contains(strtolower($project->ticket_prefix ?? ''), $needle);
        });
    }

    /**
     * Users that can be picked as a board filter for the given project:
     * everyone assigned to at least one of its tickets, ordered by name.
     */
    public function assignableUsers(Project $project): Collection
    {
        return User::query()
            ->whereHas('assignedTickets', function (Builder $query) use ($project): void {
                $query->where('tickets.project_id', $project->id);
            })
            ->orderBy('name')
            ->get();
    }
}
