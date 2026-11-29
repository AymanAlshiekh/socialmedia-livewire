<?php

use App\Models\Card;
use Flux\Flux;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

// Each card is its own component so its half-typed title is isolated: a board poll or sort would
// otherwise send the draft to the server too, and clear the wire:dirty indicator without saving.
new class extends Component {
    #[Locked]
    public int $cardId;

    #[Validate('required|string|max:255')]
    public string $title = '';

    /**
     * Mount the component.
     */
    public function mount(Card $card): void
    {
        $this->authorize('update', $card);

        $this->cardId = $card->id;
        $this->title = $card->title;
    }

    /**
     * Save the edited title.
     */
    public function rename(): void
    {
        $card = $this->findCard();

        $this->authorize('update', $card);

        $card->update($this->validate());

        // Saving an unchanged title is harmless, but must not claim that something was renamed.
        if ($card->wasChanged('title')) {
            Flux::toast(variant: 'success', text: __('Card renamed.'));
        }
    }

    /**
     * Delete the card.
     */
    public function delete(): void
    {
        $card = $this->findCard();

        $this->authorize('delete', $card);

        $card->delete();

        // The board listens for this and re-renders without the card.
        $this->dispatch('card-deleted');

        Flux::toast(variant: 'success', text: __('Card deleted.'));
    }

    /**
     * Protected, so the browser cannot call it.
     */
    protected function findCard(): Card
    {
        return Card::findOrFail($this->cardId);
    }
}; ?>

<div class="flex items-start gap-2 rounded-lg border border-zinc-200 bg-white p-3 shadow-xs dark:border-zinc-700 dark:bg-zinc-900" data-test="card">
    <flux:icon.bars-2 variant="mini" class="mt-1.5 shrink-0 cursor-grab text-zinc-400" />

    {{-- wire:sort:ignore: pressing inside the controls must edit or click, never start a drag. --}}
    <div class="min-w-0 flex-1" wire:sort:ignore>
        <form wire:submit="rename" class="flex items-center gap-1">
            {{--
                Enter saves through wire:submit, leaving the field saves through blur.
                Plain wire:model (not .blur) keeps the draft in the browser on every keystroke, which is
                what wire:dirty compares with the last server value. $dirty skips pointless requests.
                The "!" (important) is needed: the field is focused while dirty, and focus:border-* would win.
            --}}
            <input
                type="text"
                wire:model="title"
                wire:dirty.class="border-amber-500!"
                x-on:blur="$wire.$dirty('title') && $wire.rename()"
                maxlength="255"
                aria-label="{{ __('Card title') }}"
                class="w-full min-w-0 rounded-md border border-transparent bg-transparent px-2 py-1 text-sm text-zinc-800 hover:border-zinc-300 focus:border-zinc-400 focus:outline-none dark:text-white"
            />

            {{-- mousedown.prevent keeps the focus in the input, so a click does not also save through blur. --}}
            <flux:button
                type="submit"
                size="xs"
                variant="ghost"
                :loading="false"
                x-on:mousedown.prevent
                wire:loading.attr="disabled"
                wire:target="rename"
                :aria-label="__('Save title')"
            >
                <flux:icon.check variant="micro" wire:loading.remove wire:target="rename" />
                <flux:icon.loading variant="micro" wire:loading wire:target="rename" />
            </flux:button>

            {{-- wire:confirm only guards against accidents; delete() does the real authorization. --}}
            <flux:button
                type="button"
                size="xs"
                variant="ghost"
                :loading="false"
                wire:click="delete"
                wire:confirm="{{ __('Delete this card?') }}"
                wire:loading.attr="disabled"
                wire:target="delete"
                :aria-label="__('Delete card')"
            >
                <flux:icon.trash variant="micro" wire:loading.remove wire:target="delete" />
                <flux:icon.loading variant="micro" wire:loading wire:target="delete" />
            </flux:button>
        </form>

        <p wire:dirty wire:target="title" class="px-2 text-xs text-amber-600 dark:text-amber-400">
            {{ __('Unsaved changes') }}
        </p>

        @error('title')
            <p class="px-2 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
        @enderror
    </div>
</div>
