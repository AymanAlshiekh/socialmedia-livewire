<?php

use App\Models\Post;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->post = Post::factory()->for($this->user)->create([
        'title' => 'Original title',
        'body' => 'Original body',
    ]);
});

test('guests are redirected to the login page', function () {
    $this->get(route('posts.edit', $this->post))->assertRedirect(route('login'));
});

test('the edit page is displayed to the owner', function () {
    $this->actingAs($this->user)
        ->get(route('posts.edit', $this->post))
        ->assertOk()
        ->assertSeeLivewire('pages::posts.edit');
});

test('the edit page of another user is forbidden', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('posts.edit', $this->post))
        ->assertForbidden();
});

test('the form is filled from the post', function () {
    Livewire::actingAs($this->user)
        ->test('pages::posts.edit', ['post' => $this->post])
        ->assertSetStrict('form.title', 'Original title')
        ->assertSetStrict('form.body', 'Original body');
});

test('a post can be updated', function () {
    Livewire::actingAs($this->user)
        ->test('pages::posts.edit', ['post' => $this->post])
        ->set('form.title', 'Updated title')
        ->set('form.body', 'Updated body')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSessionHas('toast', ['message' => 'Post updated.', 'type' => 'success'])
        ->assertRedirect(route('posts.index'));

    expect($this->post->fresh())
        ->title->toBe('Updated title')
        ->body->toBe('Updated body')
        ->user_id->toBe($this->user->id);
});

test('invalid data is rejected', function (string $field, string $value, string $rule) {
    Livewire::actingAs($this->user)
        ->test('pages::posts.edit', ['post' => $this->post])
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors([$field => $rule])
        ->assertNoRedirect();

    expect($this->post->fresh())
        ->title->toBe('Original title')
        ->body->toBe('Original body');
})->with([
    'title is required' => ['form.title', '', 'required'],
    'title is too long' => ['form.title', str_repeat('a', 256), 'max'],
    'body is required' => ['form.body', '', 'required'],
]);

test('another user cannot mount the edit page', function () {
    Livewire::actingAs(User::factory()->create())
        ->test('pages::posts.edit', ['post' => $this->post])
        ->assertForbidden();
});

test('saving is forbidden once the post belongs to another user', function () {
    $component = Livewire::actingAs($this->user)
        ->test('pages::posts.edit', ['post' => $this->post])
        ->set('form.title', 'Hijacked title');

    $this->post->user()->associate(User::factory()->create())->save();

    $component->call('save')->assertForbidden();

    expect($this->post->fresh()->title)->toBe('Original title');
});

test('another user cannot save through a page mounted by the owner', function () {
    $component = Livewire::actingAs($this->user)
        ->test('pages::posts.edit', ['post' => $this->post])
        ->set('form.title', 'Hijacked title');

    $this->actingAs(User::factory()->create());

    $component->call('save')->assertForbidden();

    expect($this->post->fresh()->title)->toBe('Original title');
});

test('the post being edited cannot be swapped for another one', function () {
    $foreign = Post::factory()->create();

    $component = Livewire::actingAs($this->user)
        ->test('pages::posts.edit', ['post' => $this->post]);

    // Livewire refuses the update itself, before save() gets to authorize it.
    expect(fn () => $component->set('form.post', $foreign->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    expect($foreign->fresh()->title)->toBe($foreign->title);
});
