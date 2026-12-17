<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

/**
 * "Is this user allowed to do this to THIS project?" (Week 12, policies).
 * Abilities limit the token. Policies limit the person. Both must pass.
 * The database RLS policies repeat the same rules as a second layer.
 */
class ProjectPolicy
{
    /** Pending and rejected projects are private to the owner and reviewers. */
    public function view(User $user, Project $project): bool
    {
        return $project->status === 'approved'
            || $project->user_id === $user->id
            || $user->isReviewer();
    }

    public function create(User $user): bool
    {
        return $user->role !== 'admin'; // admins manage the platform, they do not submit
    }

    /** Only the owner edits. Admins review, they do not edit. */
    public function update(User $user, Project $project): bool
    {
        return $project->user_id === $user->id;
    }

    public function delete(User $user, Project $project): bool
    {
        return $project->user_id === $user->id || $user->isAdmin();
    }

    /** Teachers and admins review, but never their own project. */
    public function review(User $user, Project $project): bool
    {
        return $user->isReviewer() && ($user->isAdmin() || $project->user_id !== $user->id);
    }
}
