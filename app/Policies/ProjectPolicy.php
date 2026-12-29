<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('projects.view');
    }

    public function view(User $user, Project $project): bool
    {
        if (!$user->can('projects.view')) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isAccountant() || $user->all_branches) {
            return true;
        }

        if ($user->isEstimation()) {
            return $user->canAccessBranch($project->branch_id);
        }

        if ($user->isEngineer()) {
            return $project->engineer_id === $user->id || $project->branch_id === $user->branch_id;
        }

        return $user->canAccessBranch($project->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->can('projects.create');
    }

    public function open(User $user, Project $project): bool
    {
        return $user->can('projects.open') && $project->status !== 'closed';
    }

    public function update(User $user, Project $project): bool
    {
        if ($user->isSuperAdmin() || $user->isAccountant()) {
            return true;
        }

        if (!$user->can('projects.edit')) {
            return false;
        }

        if ($user->isEngineer()) {
            return $project->engineer_id === $user->id;
        }

        return $user->isCustomRole() && $user->canAccessBranch($project->branch_id);
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->isSuperAdmin() && in_array($project->status, ['popending', 'open']);
    }
}
