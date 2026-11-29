<?php

use App\Models\Post;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('guests are redirected to the login page', function () {
    $this->get(route('posts.create'))->assertRedirect(route('login'));
});

test('the create page is displayed', function () {
    $this->actingAs($this->user)
        ->get(route('posts.create'))
        ->assertOk()
        ->assertSeeLivewire('pages::posts.create');
});

test('a post can be created', function () {
    Livewire::actingAs($this->user)
        ->test('pages::posts.create')
        ->set('form.title', 'A new post')
        ->set('form.body', 'With a body')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSessionHas('toast', ['message' => 'Post created.', 'type' => 'success'])
        ->assertRedirect(route('posts.index'));

    $this->assertDatabaseCount('posts', 1);
    $this->assertDatabaseHas('posts', [
        'user_id' => $this->user->id,
        'title' => 'A new post',
        'body' => 'With a body',
    ]);
});

test('the toast is rendered on the page after the redirect', function () {
    $this->actingAs($this->user)
        ->withSession(['toast' => ['message' => 'Post created.', 'type' => 'success']])
        ->get(route('posts.index'))
        ->assertSee('data-toast="'.e('{"message":"Post created.","type":"success"}').'"', escape: false);
});

test('invalid data is rejected', function (string $field, string $value, string $rule) {
    Livewire::actingAs($this->user)
        ->test('pages::posts.create')
        ->set('form.title', 'Valid title')
        ->set('form.body', 'Valid body')
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors([$field => $rule])
        ->assertNoRedirect();

    $this->assertDatabaseEmpty('posts');
})->with([
    'title is required' => ['form.title', '', 'required'],
    'title is not only whitespace' => ['form.title', '   ', 'required'],
    'title is too long' => ['form.title', str_repeat('a', 256), 'max'],
    'body is required' => ['form.body', '', 'required'],
]);

test('a title of exactly 255 characters is accepted', function () {
    Livewire::actingAs($this->user)
        ->test('pages::posts.create')
        ->set('form.title', str_repeat('a', 255))
        ->set('form.body', 'Valid body')
        ->call('save')
        ->assertHasNoErrors();

    $this->assertDatabaseCount('posts', 1);
});

test('a field is validated on its own when it is updated', function () {
    Livewire::actingAs($this->user)
        ->test('pages::posts.create')
        ->assertSeeHtml('wire:model.live.blur="form.title"')
        ->set('form.title', '')
        ->assertHasErrors(['form.title' => 'required'])
        ->assertHasNoErrors('form.body');
});

test('the post of the form is locked', function () {
    Livewire::actingAs($this->user)
        ->test('pages::posts.create')
        ->set('form.post', Post::factory()->create()->id);
})->throws(CannotUpdateLockedPropertyException::class);
