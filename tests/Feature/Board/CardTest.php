<?php

use App\Models\Card;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->card = Card::factory()->for($this->user)->create(['title' => 'Original']);

    $this->actingAs($this->user);
});

test('a card can be renamed', function () {
    Livewire::test('pages::board.card', ['card' => $this->card])
        ->assertSet('title', 'Original')
        ->set('title', 'Renamed')
        ->call('rename')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show');

    expect($this->card->refresh()->title)->toBe('Renamed');
});

test('saving an unchanged title does not announce a rename', function () {
    Livewire::test('pages::board.card', ['card' => $this->card])
        ->call('rename')
        ->assertHasNoErrors()
        ->assertNotDispatched('toast-show');
});

test('renaming a card is validated', function (string $title, string $rule) {
    Livewire::test('pages::board.card', ['card' => $this->card])
        ->set('title', $title)
        ->call('rename')
        ->assertHasErrors(['title' => $rule]);

    expect($this->card->refresh()->title)->toBe('Original');
})->with([
    'required' => ['', 'required'],
    'max' => [str_repeat('a', 256), 'max'],
]);

test('a card can be deleted', function () {
    Livewire::test('pages::board.card', ['card' => $this->card])
        ->call('delete')
        ->assertDispatched('card-deleted');

    $this->assertModelMissing($this->card);
});

test('a card of another user cannot be opened', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::board.card', ['card' => $this->card])->assertForbidden();
});

test('a card of another user cannot be renamed', function () {
    $component = Livewire::test('pages::board.card', ['card' => $this->card]);

    $this->actingAs(User::factory()->create());

    $component->set('title', 'Hacked')->call('rename')->assertForbidden();

    expect($this->card->refresh()->title)->toBe('Original');
});

test('a card of another user cannot be deleted', function () {
    $component = Livewire::test('pages::board.card', ['card' => $this->card]);

    $this->actingAs(User::factory()->create());

    $component->call('delete')->assertForbidden();

    $this->assertModelExists($this->card);
});

test('the card id cannot be changed by the client', function () {
    Livewire::test('pages::board.card', ['card' => $this->card])
        ->set('cardId', Card::factory()->create()->id);
})->throws(CannotUpdateLockedPropertyException::class);
