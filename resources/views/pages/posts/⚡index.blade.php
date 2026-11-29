<?php

use App\Models\Post;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Posts')] class extends Component {
    use WithPagination;

    // User input, from both the search box and the query string. It is only ever bound as a
    // query parameter. `except` keeps an empty ?search= out of the URL.
    #[Url(except: '')]
    public string $search = '';

    /**
     * Go back to the first page, the current one may not exist in the new results.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Delete the given post.
     *
     * Anyone can call this with any ID, so the policy check is the real protection. The binding
     * is not scoped to the user: another user's post is found, then refused with a 403.
     */
    public function delete(Post $post): void
    {
        $this->authorize('delete', $post);

        $post->delete();

        // Step back when the last post of the last page was deleted. Computed results are
        // memoized for the request, so they are unset after moving to the previous page.
        if ($this->posts->isEmpty() && $this->getPage() > 1) {
            $this->previousPage();

            unset($this->posts);
        }

        $this->dispatch('toast', message: __('Post deleted.'), type: 'success');
    }

    /**
     * Computed, not a public property: the posts are memoized for this request only and are
     * never sent to the browser. Not `cache: true`, which would be shared between users.
     */
    #[Computed]
    public function posts(): LengthAwarePaginator
    {
        return Auth::user()
            ->posts()
            ->search($this->search)
            ->latest('id')
            ->paginate(10);
    }
}; ?>

<section class="mx-auto w-full max-w-3xl space-y-6">
    <div class="flex items-center justify-between gap-4">
        <flux:heading size="xl" level="1">{{ __('Posts') }}</flux:heading>

        <flux:button variant="primary" icon="plus" :href="route('posts.create')" wire:navigate>
            {{ __('New post') }}
        </flux:button>
    </div>

    {{-- .live sends a request while typing, .debounce waits for a 300ms pause first. --}}
    <flux:input
        wire:model.live.debounce.300ms="search"
        type="search"
        icon="magnifying-glass"
        :placeholder="__('Search posts...')"
        :aria-label="__('Search posts')"
    />

    @if ($this->posts->isNotEmpty())
        <ul class="space-y-3">
            @foreach ($this->posts as $post)
                <livewire:post-item :$post wire:key="post-{{ $post->id }}" />
            @endforeach
        </ul>

        {{ $this->posts->links() }}
    @elseif (trim($search) !== '')
        <flux:text class="py-12 text-center">{{ __('No posts match your search.') }}</flux:text>
    @else
        <flux:text class="py-12 text-center">{{ __('You have no posts yet.') }}</flux:text>
    @endif
</section>
