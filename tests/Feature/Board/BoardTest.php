<?php

use App\Enums\CardStatus;
use App\Models\Card;
use App\Models\User;
use Livewire\Livewire;

/**
 * Titles of a user's column, in board order.
 *
 * @return array<int, string>
 */
function columnTitles(User $user, CardStatus $status): array
{
    return $user->cards()->where('status', $status)->orderBy('position')->pluck('title')->all();
}

/**
 * Create one card per title, positioned in the given order.
 */
function fillColumn(User $user, CardStatus $status, string ...$titles): void
{
    foreach (array_values($titles) as $position => $title) {
        Card::factory()->for($user)->create(compact('status', 'position', 'title'));
    }
}

function cardTitled(string $title): Card
{
    return Card::where('title', $title)->sole();
}

beforeEach(function () {
    $this->user = User::factory()->create();

    $this->actingAs($this->user);
});

test('guests are redirected to the login page', function () {
    auth()->logout();

    $this->get(route('board'))->assertRedirect(route('login'));
});

test('the board page renders a column per status', function () {
    $response = $this->get(route('board'))->assertOk();

    foreach (CardStatus::cases() as $status) {
        $response->assertSee($status->label());
        $response->assertSee('wire:sort:group-id="'.$status->value.'"', false);
    }
});

test('users only see their own cards', function () {
    fillColumn($this->user, CardStatus::Todo, 'My card');
    fillColumn(User::factory()->create(), CardStatus::Todo, 'Private card');

    $this->get(route('board'))
        ->assertSee('My card')
        ->assertDontSee('Private card');
});

test('a card is added to the end of the chosen column', function () {
    fillColumn($this->user, CardStatus::Done, 'First', 'Second');

    Livewire::test('pages::board.index')
        ->set('showCreateModal', true)
        ->set('title', 'Third')
        ->set('status', CardStatus::Done->value)
        ->call('createCard')
        ->assertHasNoErrors()
        ->assertSet('showCreateModal', false)
        ->assertSet('title', '')
        ->assertSet('status', CardStatus::Todo->value)
        ->assertDispatched('toast-show');

    expect(cardTitled('Third'))
        ->user_id->toBe($this->user->id)
        ->status->toBe(CardStatus::Done)
        ->position->toBe(2);
});

test('the first card of a column gets position zero', function () {
    Livewire::test('pages::board.index')
        ->set('title', 'Only card')
        ->call('createCard')
        ->assertHasNoErrors();

    expect(cardTitled('Only card')->position)->toBe(0);
});

test('creating a card is validated', function (string $field, string $value, string $rule) {
    Livewire::test('pages::board.index')
        ->set('showCreateModal', true)
        ->set('title', 'Valid title')
        ->set($field, $value)
        ->call('createCard')
        ->assertHasErrors([$field => $rule])
        ->assertSet('showCreateModal', true);

    expect(Card::count())->toBe(0);
})->with([
    'title is required' => ['title', '', 'required'],
    'title is too long' => ['title', str_repeat('a', 256), 'max'],
    'status is required' => ['status', '', 'required'],
    'status is not in the enum' => ['status', 'archived', 'Illuminate\Validation\Rules\Enum'],
]);

test('a card can be moved within a column', function (string $title, int $position, array $expected) {
    fillColumn($this->user, CardStatus::Todo, 'A', 'B', 'C');

    Livewire::test('pages::board.index')
        ->call('moveCard', cardTitled($title)->id, $position, CardStatus::Todo->value)
        ->assertOk();

    expect(columnTitles($this->user, CardStatus::Todo))->toBe($expected)
        ->and($this->user->cards()->orderBy('position')->pluck('position')->all())->toBe([0, 1, 2]);
})->with([
    'down' => ['A', 2, ['B', 'C', 'A']],
    'up' => ['C', 0, ['C', 'A', 'B']],
    'to the same place' => ['B', 1, ['A', 'B', 'C']],
    'past the end is clamped' => ['A', 999, ['B', 'C', 'A']],
    'before the start is clamped' => ['C', -5, ['C', 'A', 'B']],
]);

test('a card can be moved between columns', function () {
    fillColumn($this->user, CardStatus::Todo, 'A', 'B', 'C');
    fillColumn($this->user, CardStatus::Done, 'X', 'Y');

    Livewire::test('pages::board.index')
        ->call('moveCard', cardTitled('A')->id, 1, CardStatus::Done->value)
        ->assertOk();

    expect(columnTitles($this->user, CardStatus::Todo))->toBe(['B', 'C'])
        ->and(columnTitles($this->user, CardStatus::Done))->toBe(['X', 'A', 'Y'])
        ->and(cardTitled('A'))->status->toBe(CardStatus::Done)->position->toBe(1)
        ->and(cardTitled('B')->position)->toBe(0)
        ->and(cardTitled('Y')->position)->toBe(2);
});

test('a card can be moved to an empty column', function () {
    fillColumn($this->user, CardStatus::Todo, 'A');

    Livewire::test('pages::board.index')
        ->call('moveCard', cardTitled('A')->id, 0, CardStatus::InProgress->value);

    expect(cardTitled('A'))->status->toBe(CardStatus::InProgress)->position->toBe(0);
});

test('moving a card leaves the boards of other users alone', function () {
    $other = User::factory()->create();
    fillColumn($this->user, CardStatus::Todo, 'A', 'B');
    fillColumn($other, CardStatus::Todo, 'X', 'Y');

    Livewire::test('pages::board.index')
        ->call('moveCard', cardTitled('A')->id, 1, CardStatus::Todo->value);

    expect(columnTitles($other, CardStatus::Todo))->toBe(['X', 'Y']);
});

test('a card of another user cannot be moved', function () {
    $other = User::factory()->create();
    fillColumn($other, CardStatus::Todo, 'X', 'Y');

    Livewire::test('pages::board.index')
        ->call('moveCard', cardTitled('X')->id, 0, CardStatus::Done->value)
        ->assertForbidden();

    expect(columnTitles($other, CardStatus::Todo))->toBe(['X', 'Y'])
        ->and(columnTitles($other, CardStatus::Done))->toBe([]);
});

test('a card cannot be moved to a column that does not exist', function () {
    fillColumn($this->user, CardStatus::Todo, 'A');

    Livewire::test('pages::board.index')
        ->call('moveCard', cardTitled('A')->id, 0, 'archived')
        ->assertStatus(422);

    expect(cardTitled('A'))->status->toBe(CardStatus::Todo)->position->toBe(0);
});

test('the stats reflect new cards on refresh', function () {
    fillColumn(User::factory()->create(), CardStatus::Todo, 'Not mine');

    $board = Livewire::test('pages::board.index');

    expect($board->get('cardCounts'))->toBe(['todo' => 0, 'in_progress' => 0, 'done' => 0]);

    fillColumn($this->user, CardStatus::Todo, 'A', 'B');
    fillColumn($this->user, CardStatus::Done, 'C');

    $board->call('$refresh');

    expect($board->get('cardCounts'))->toBe(['todo' => 2, 'in_progress' => 0, 'done' => 1]);
});

test('the board drops a deleted card when it is notified', function () {
    fillColumn($this->user, CardStatus::Todo, 'A');

    $board = Livewire::test('pages::board.index');

    $card = cardTitled('A');
    $board->assertSeeHtml('wire:key="card-'.$card->id.'"');

    $card->delete();

    $board->dispatch('card-deleted')->assertDontSeeHtml('wire:key="card-'.$card->id.'"');
});
