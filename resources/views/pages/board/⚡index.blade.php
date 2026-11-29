<?php

use App\Enums\CardStatus;
use App\Models\Card;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Enum;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

// #[On] on the class (not on a method) runs $refresh, so no extra public method is exposed.
new #[Title('Board')] #[On('card-deleted')] class extends Component {
    public bool $showCreateModal = false;

    // onUpdate: false, because a poll also sends the half-filled form; validate only in createCard().
    #[Validate('required|string|max:255', onUpdate: false)]
    public string $title = '';

    // A string, not CardStatus: an invalid value then fails validation instead of failing hydration.
    #[Validate(['required', new Enum(CardStatus::class)], onUpdate: false)]
    public string $status = CardStatus::Todo->value;

    /**
     * The current user's cards, grouped by column.
     *
     * @return Collection<string, Collection<int, Card>>
     */
    #[Computed]
    public function cardsByStatus(): Collection
    {
        return Auth::user()->cards()
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Card $card) => $card->status->value);
    }

    /**
     * Card totals for the stats island. One aggregate query, so a poll never loads the cards.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function cardCounts(): array
    {
        $totals = Auth::user()->cards()
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return collect(CardStatus::cases())
            ->mapWithKeys(fn (CardStatus $status) => [$status->value => (int) $totals->get($status->value, 0)])
            ->all();
    }

    /**
     * Add a card to the end of the chosen column.
     */
    public function createCard(): void
    {
        $this->authorize('create', Card::class);

        $validated = $this->validate();

        DB::transaction(function () use ($validated) {
            $this->lockBoard();

            $lastPosition = Auth::user()->cards()->where('status', $validated['status'])->max('position');

            Auth::user()->cards()->create([
                ...$validated,
                'position' => $lastPosition === null ? 0 : $lastPosition + 1,
            ]);
        });

        $this->reset('showCreateModal', 'title', 'status');

        Flux::toast(variant: 'success', text: __('Card created.'));
    }

    /**
     * Handle a drop: wire:sort sends the card ID, its new zero-based index and the column's group-id.
     */
    public function moveCard(int $cardId, int $position, string $status): void
    {
        $column = CardStatus::tryFrom($status);

        abort_if($column === null, 422);

        $card = Card::findOrFail($cardId);

        $this->authorize('update', $card);

        DB::transaction(function () use ($card, $column, $position) {
            $this->lockBoard();

            // Re-read inside the lock: another tab may have moved the card since we loaded it.
            $source = $card->refresh()->status;

            $cards = $this->orderedColumn($column)->reject(fn (Card $other) => $other->is($card))->values();

            $card->status = $column;

            // The client's index is never stored: it is clamped, then positions are renumbered from 0.
            $cards->splice(max(0, min($position, $cards->count())), 0, [$card]);

            $this->renumber($cards);

            if ($source !== $column) {
                $this->renumber($this->orderedColumn($source));
            }
        });
    }

    /**
     * Serialize changes to one user's board. Locking the user row also covers empty columns.
     */
    protected function lockBoard(): void
    {
        User::whereKey(Auth::id())->lockForUpdate()->firstOrFail();
    }

    /**
     * @return Collection<int, Card>
     */
    protected function orderedColumn(CardStatus $status): Collection
    {
        return Auth::user()->cards()
            ->where('status', $status)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * Store consecutive positions. save() skips cards that did not change.
     *
     * @param  Collection<int, Card>  $cards
     */
    protected function renumber(Collection $cards): void
    {
        $cards->values()->each(function (Card $card, int $position) {
            $card->position = $position;
            $card->save();
        });
    }
}; ?>

<section class="flex w-full flex-col gap-6">
    <header class="flex flex-wrap items-center gap-4">
        <flux:heading size="xl" level="1">{{ __('Board') }}</flux:heading>

        {{--
            Only for moveCard, and only when it takes longer than 200ms. Not .delay.flex: Livewire's CSS
            does not hide that combination before the first request, so the flex layout is on a child.
        --}}
        <div wire:loading.delay wire:target="moveCard" role="status">
            <span class="flex items-center gap-2 text-sm text-zinc-500">
                <flux:icon.loading variant="micro" />
                {{ __('Saving order…') }}
            </span>
        </div>

        <flux:spacer />

        {{-- Assigning through $wire changes the browser state only: no request is needed to open the modal. --}}
        <flux:button variant="primary" icon="plus" x-on:click="$wire.showCreateModal = true" data-test="open-create-modal">
            {{ __('Add card') }}
        </flux:button>
    </header>

    {{--
        Why an island: wire:poll placed on the board would re-render every column and card each time.
        Inside the island, the poll re-renders this panel only.
        .visible: the poll pauses while the panel is scrolled out of view. Switching browser tabs is a
        different mechanism: Livewire throttles (about 95% fewer polls) instead of stopping.
        always: true also renders the island with the board, so the counts are not stale after a move.
    --}}
    @island(name: 'stats', always: true)
        <div wire:poll.visible.30s class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-lg border border-zinc-200 p-4 text-sm dark:border-zinc-700" data-test="stats">
            @foreach (CardStatus::cases() as $column)
                <span wire:key="stat-{{ $column->value }}">
                    {{ $column->label() }}: <strong>{{ $this->cardCounts[$column->value] }}</strong>
                </span>
            @endforeach

            <span class="text-zinc-500">{{ __('Last updated: :time', ['time' => now()->format('H:i:s T')]) }}</span>
        </div>
    @endisland

    <div class="grid gap-4 md:grid-cols-3">
        @foreach (CardStatus::cases() as $column)
            <div wire:key="col-{{ $column->value }}" class="rounded-xl bg-zinc-100 p-3 dark:bg-zinc-700/40" data-test="column-{{ $column->value }}">
                <flux:heading level="2" class="mb-3 px-1">{{ $column->label() }}</flux:heading>

                {{--
                    wire:sort           the action to call after a drop
                    wire:sort:group     columns with the same group can exchange cards
                    wire:sort:group-id  sent as the third argument: the column the card was dropped in
                --}}
                <div
                    wire:sort="moveCard"
                    wire:sort:group="cards"
                    wire:sort:group-id="{{ $column->value }}"
                    class="flex min-h-24 flex-col gap-2"
                >
                    @foreach ($this->cardsByStatus->get($column->value, []) as $card)
                        <div wire:key="card-{{ $card->id }}" wire:sort:item="{{ $card->id }}">
                            <livewire:pages::board.card :$card wire:key="card-component-{{ $card->id }}" />
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    {{--
        wire:show toggles CSS display, so the form is always in the HTML: fine here, nothing in it is restricted.
        wire:cloak hides it until Livewire has booted; without it the open modal flashes on page load.
        x-trap needs a visible modal to move the focus into it, and wire:show (like x-show) waits for the
        next animation frame to display it. So "trapped" follows the property one frame later.
    --}}
    <div
        x-data="{ trapped: false }"
        x-init="$watch('$wire.showCreateModal', (shown) => requestAnimationFrame(() => (trapped = shown)))"
        wire:show="showCreateModal"
        wire:cloak
        x-transition.opacity
        x-trap="trapped"
        x-on:keydown.escape.window="$wire.showCreateModal = false"
        role="dialog"
        aria-modal="true"
        aria-labelledby="create-card-heading"
        class="fixed inset-0 z-40 flex items-center justify-center bg-black/50 p-4"
        data-test="create-modal"
    >
        <form
            wire:submit="createCard"
            x-on:click.outside="$wire.showCreateModal = false"
            class="w-full max-w-md space-y-6 rounded-xl bg-white p-6 shadow-lg dark:bg-zinc-800"
        >
            <flux:heading size="lg" level="2" id="create-card-heading">{{ __('Add card') }}</flux:heading>

            <flux:input wire:model="title" :label="__('Title')" type="text" required maxlength="255" />

            <flux:select wire:model="status" :label="__('Column')">
                @foreach (CardStatus::cases() as $column)
                    <flux:select.option wire:key="option-{{ $column->value }}" value="{{ $column->value }}">{{ $column->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" x-on:click="$wire.showCreateModal = false">
                    {{ __('Cancel') }}
                </flux:button>

                <flux:button type="submit" variant="primary" :loading="false" wire:loading.attr="disabled" wire:target="createCard">
                    <span wire:loading.remove wire:target="createCard">{{ __('Add card') }}</span>
                    <span wire:loading wire:target="createCard">{{ __('Adding…') }}</span>
                </flux:button>
            </div>
        </form>
    </div>
</section>
