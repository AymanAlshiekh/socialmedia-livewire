<?php

use App\Models\Post;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    // Not #[Reactive]: props are read once, on mount, and this row never has to follow a later
    // change. Editing happens on another page (the list is mounted again afterwards), and a
    // deleted or filtered-out row disappears through its wire:key. #[Reactive] would be needed
    // if the parent could change the post while the row stays on screen.
    #[Locked]
    public Post $post;

    public function mount(): void
    {
        $this->authorize('view', $this->post);
    }
}; ?>

<li class="flex items-start justify-between gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
    <div class="min-w-0">
        <flux:heading class="truncate">{{ $post->title }}</flux:heading>
        <flux:text class="mt-1 line-clamp-2 break-words">{{ $post->body }}</flux:text>
    </div>

    <div class="flex shrink-0 gap-2">
        <flux:button size="sm" icon="pencil-square" :href="route('posts.edit', $post)" wire:navigate>
            {{ __('Edit') }}
        </flux:button>

        {{--
            $parent.delete() calls the index page directly: one request, but this row only works
            inside a parent that has a delete() method. Prefer it for a tight parent/child pair.

            The alternative is an event. The child announces it, any component may listen:

                wire:click="$dispatch('post-deleted', { post: {{ $post->id }} })"

                #[On('post-deleted')]
                public function delete(Post $post): void { ... }

            Prefer it when the child is reused under different parents, or when several components
            react. Either way the payload is user input, and the listener must authorize it.
        --}}
        <flux:button
            size="sm"
            variant="danger"
            icon="trash"
            wire:click="$parent.delete({{ $post->id }})"
            wire:confirm="{{ __('Are you sure you want to delete this post?') }}"
            data-test="delete-post-button"
        >
            {{ __('Delete') }}
        </flux:button>
    </div>
</li>
