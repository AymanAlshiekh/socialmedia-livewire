<?php

use App\Livewire\Forms\PostForm;
use App\Models\Post;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Edit post')] class extends Component {
    public PostForm $form;

    /**
     * Mount the component. Runs once, on page load.
     */
    public function mount(Post $post): void
    {
        $this->authorize('update', $post);

        $this->form->setPost($post);
    }

    /**
     * Update the post.
     *
     * Authorized again: mount() does not run on later requests, so without this check a user
     * who lost access after opening the page could still save.
     */
    public function save(): void
    {
        $this->authorize('update', $this->form->post);

        $this->form->update();

        // Flashed rather than dispatched, so that it outlives the redirect (see toast-bridge).
        session()->flash('toast', ['message' => __('Post updated.'), 'type' => 'success']);

        $this->redirectRoute('posts.index', navigate: true);
    }
}; ?>

<section class="mx-auto w-full max-w-3xl space-y-6">
    <flux:heading size="xl" level="1">{{ __('Edit post') }}</flux:heading>

    <form wire:submit="save" class="space-y-6">
        {{--
            Livewire 4: `.blur` alone only delays the sync in the browser, `.live.blur` sends the request.
            It is skipped when nothing changed, so an untouched empty field is only validated on save.
        --}}
        <flux:input wire:model.live.blur="form.title" :label="__('Title')" type="text" required autofocus />

        <flux:textarea wire:model.live.blur="form.body" :label="__('Body')" rows="8" required />

        <div class="flex gap-2">
            <flux:button variant="primary" type="submit" data-test="save-post-button">{{ __('Save') }}</flux:button>
            <flux:button variant="ghost" :href="route('posts.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
        </div>
    </form>
</section>
