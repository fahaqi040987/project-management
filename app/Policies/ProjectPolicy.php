<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Project;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class ProjectPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('view_any_project');
    }

    public function view(AuthUser $authUser, Project $project): bool
    {
        if (! $authUser->can('view_project')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $project->members()->where('users.id', $authUser->id)->exists();
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('create_project');
    }

    public function update(AuthUser $authUser, Project $project): bool
    {
        if (! $authUser->can('update_project')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $project->members()->where('users.id', $authUser->id)->exists();
    }

    public function delete(AuthUser $authUser, Project $project): bool
    {
        if (! $authUser->can('delete_project')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $project->members()->where('users.id', $authUser->id)->exists();
    }

    public function restore(AuthUser $authUser, Project $project): bool
    {
        if (! $authUser->can('restore_project')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $project->members()->where('users.id', $authUser->id)->exists();
    }

    public function forceDelete(AuthUser $authUser, Project $project): bool
    {
        if (! $authUser->can('force_delete_project')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $project->members()->where('users.id', $authUser->id)->exists();
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('force_delete_any_project');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('restore_any_project');
    }

    public function replicate(AuthUser $authUser, Project $project): bool
    {
        if (! $authUser->can('replicate_project')) {
            return false;
        }
        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        return $project->members()->where('users.id', $authUser->id)->exists();
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('reorder_project');
    }
}
