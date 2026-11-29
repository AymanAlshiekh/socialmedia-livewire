<?php

namespace App\Policies;

use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    /**
     * Determine whether the user can create posts.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the post.
     */
    public function view(User $user, Post $post): bool
    {
        return $this->owns($user, $post);
    }

    /**
     * Determine whether the user can update the post.
     */
    public function update(User $user, Post $post): bool
    {
        return $this->owns($user, $post);
    }

    /**
     * Determine whether the user can delete the post.
     */
    public function delete(User $user, Post $post): bool
    {
        return $this->owns($user, $post);
    }

    /**
     * Ownership is the only rule, so it lives in one place.
     */
    protected function owns(User $user, Post $post): bool
    {
        return $post->user_id === $user->id;
    }
}
