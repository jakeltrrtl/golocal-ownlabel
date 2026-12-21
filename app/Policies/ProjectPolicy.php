<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

/**
 * Directors can do everything. Suppliers and MNGP only see, and work on,
 * projects they have been assigned to.
 */
class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        return $user->isDirector() || $project->hasMember($user);
    }

    public function create(User $user): bool
    {
        return true;
    }

    /** Rename, change dates, journey and status, assign people. */
    public function manage(User $user, Project $project): bool
    {
        return $user->isDirector();
    }

    public function comment(User $user, Project $project): bool
    {
        return $this->view($user, $project);
    }

    /** Ask the AI for concepts and chat with it about a design. */
    public function design(User $user, Project $project): bool
    {
        return $this->view($user, $project);
    }

    /** Sign off a design concept: directors, or the person who started the project. */
    public function approveDesign(User $user, Project $project): bool
    {
        return $user->isDirector() || ($project->created_by === $user->id && $project->hasMember($user));
    }

    /** Ask the AI to draft the cutter guide and print spec. */
    public function production(User $user, Project $project): bool
    {
        return $user->isDirector();
    }
}
