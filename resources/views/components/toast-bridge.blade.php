{{--
    Turns the app's own `toast` event into a Flux toast, from any component:

        $this->dispatch('toast', message: __('Saved.'), type: 'success');

    and, to survive a redirect, reads the same payload from the session on page load:

        session()->flash('toast', ['message' => __('Saved.'), 'type' => 'success']);

    `type` is a Flux variant: success, warning or danger. Flux handles stacking and auto-hide.

    Must stay outside @persist, so that x-init runs again after every wire:navigate visit. The
    payload is removed once shown, so going back does not replay it from the cached page.
--}}
<div
    x-data="{
        show({ message, type = 'success' }) {
            $flux.toast({ text: message, variant: type, duration: 5000 })
        },
    }"
    x-init="
        if ($el.dataset.toast) {
            let toast = JSON.parse($el.dataset.toast)
            $el.removeAttribute('data-toast')
            $nextTick(() => show(toast))
        }
    "
    x-on:toast.window="show($event.detail)"
    @if (session()->has('toast')) data-toast="{{ json_encode(session('toast')) }}" @endif
    hidden
></div>
