<?php

use Livewire\Component;

// Livewire only boots wire:offline inside a component, and the layout itself is plain Blade,
// so the banner needs this (otherwise empty) component around it.
new class extends Component {}; ?>

<div>
    {{-- Hidden by Livewire's own CSS until the browser fires its "offline" event. --}}
    <div
        wire:offline
        role="alert"
        class="fixed inset-x-0 top-0 z-50 bg-amber-500 px-4 py-2 text-center text-sm font-medium text-white"
    >
        {{ __('You are offline') }}
    </div>
</div>
