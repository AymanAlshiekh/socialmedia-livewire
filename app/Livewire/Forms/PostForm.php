<?php

namespace App\Livewire\Forms;

use App\Models\Post;
use App\Models\User;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Form;

/**
 * Shared by the create and edit pages. The form owns the fields, the rules and the
 * persistence; the pages own authorization, the toast and the redirect.
 */
class PostForm extends Form
{
    /**
     * The post being edited, or null when creating.
     *
     * Locked so the browser cannot swap it for another post. The edit page still
     * authorizes on every save: a lock stops tampering, it does not check ownership.
     */
    #[Locked]
    public ?Post $post = null;

    // Besides providing the rules for validate(), #[Validate] also validates the single
    // property whenever it is updated from the browser (see wire:model.live.blur).
    #[Validate(['required', 'string', 'max:255'])]
    public string $title = '';

    #[Validate(['required', 'string'])]
    public string $body = '';

    /**
     * Fill the form from an existing post.
     */
    public function setPost(Post $post): void
    {
        $this->post = $post;

        $this->fill($post->only(['title', 'body']));
    }

    /**
     * Validate the form and create a post owned by the given user.
     */
    public function store(User $user): Post
    {
        // validate() returns only the validated keys, so nothing else can be persisted.
        return $user->posts()->create($this->validate());
    }

    /**
     * Validate the form and update the post being edited.
     */
    public function update(): void
    {
        $this->post->update($this->validate());
    }
}
