<?php

use App\Models\Post;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('guests are redirected to the login page', function () {
    $this->get(route('posts.index'))->assertRedirect(route('login'));
});

test('unverified users are redirected to the verification notice', function () {
    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('posts.index'))->assertRedirect(route('verification.notice'));
});

test('users who lost their verification cannot act from a page that is still open', function () {
    $post = Post::factory()->for($this->user)->create();

    // Livewire::test() does not run route middleware, so this sends the real update request.
    $html = $this->actingAs($this->user)->get(route('posts.index'))->getContent();

    preg_match('/wire:snapshot="([^"]+)"[^>]*wire:name="pages::posts.index"/', $html, $matches);

    $this->user->forceFill(['email_verified_at' => null])->save();

    $this->withHeaders(['X-Livewire' => 'true'])
        ->postJson(Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => html_entity_decode($matches[1]),
            'updates' => [],
            'calls' => [['method' => 'delete', 'params' => [$post->id], 'path' => '']],
        ]]])
        ->assertForbidden();

    $this->assertModelExists($post);
});

test('the index page is displayed', function () {
    Post::factory()->for($this->user)->create();

    $this->actingAs($this->user)
        ->get(route('posts.index'))
        ->assertOk()
        ->assertSeeLivewire('pages::posts.index')
        ->assertSeeLivewire('post-item');
});

test('users only see their own posts', function () {
    Post::factory()->for($this->user)->create(['title' => 'My own post']);
    Post::factory()->create(['title' => 'Post of somebody else']);

    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->assertSee('My own post')
        ->assertDontSee('Post of somebody else');
});

test('posts are paginated, newest first', function () {
    Post::factory()->for($this->user)->create(['title' => 'Oldest post']);
    Post::factory()->for($this->user)->count(10)->create();

    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->assertDontSee('Oldest post')
        ->call('nextPage')
        ->assertSee('Oldest post');
});

test('posts can be searched by title and body', function (array $attributes) {
    $matching = Post::factory()->for($this->user)->create(['title' => 'Plain', 'body' => 'Plain', ...$attributes]);
    Post::factory()->for($this->user)->create(['title' => 'Plain', 'body' => 'Plain']);

    $component = Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->set('search', 'needle');

    // Livewire renders already mounted children as empty placeholders on an update, so the rows
    // are not in the HTML anymore. The query result is asserted instead.
    expect($component->get('posts')->modelKeys())->toBe([$matching->id]);
})->with([
    'title' => [['title' => 'A Needle in the title']],
    'body' => [['body' => 'A needle in the body']],
]);

test('searching for zero is not treated as an empty search', function () {
    Post::factory()->for($this->user)->create(['title' => 'Plain', 'body' => 'Plain']);

    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->set('search', '0')
        ->assertSee('No posts match your search.');
});

test('wildcard characters are searched literally', function (string $character) {
    $matching = Post::factory()->for($this->user)->create(['title' => "Discount 50{$character} off", 'body' => 'Plain']);
    Post::factory()->for($this->user)->create(['title' => 'Discount 50x off', 'body' => 'Plain']);

    $component = Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->set('search', "50{$character} off");

    expect($component->get('posts')->modelKeys())->toBe([$matching->id]);
})->with(['%', '_', '!', '\\']);

test('search never returns the posts of another user', function (string $column) {
    Post::factory()->create([$column => 'needle']);

    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->set('search', 'needle')
        ->assertSee('No posts match your search.');
})->with(['title', 'body']);

test('searching resets the page', function () {
    Post::factory()->for($this->user)->count(11)->create();

    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->call('nextPage')
        ->assertSetStrict('paginators.page', 2)
        ->set('search', 'anything')
        ->assertSetStrict('paginators.page', 1);
});

test('search is read from the url', function () {
    Post::factory()->for($this->user)->create(['title' => 'Needle post']);
    Post::factory()->for($this->user)->create(['title' => 'Hidden post', 'body' => 'Plain']);

    Livewire::actingAs($this->user)
        ->withQueryParams(['search' => 'needle'])
        ->test('pages::posts.index')
        ->assertSetStrict('search', 'needle')
        ->assertSee('Needle post')
        ->assertDontSee('Hidden post');
});

test('a malformed search in the url does not break the page', function () {
    $this->actingAs($this->user)
        ->get(route('posts.index', ['search' => ['not', 'a', 'string']]))
        ->assertOk();
});

test('an empty state is shown when there are no posts', function () {
    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->assertSee('You have no posts yet.');
});

test('an empty state is shown when no posts match the search', function () {
    Post::factory()->for($this->user)->create();

    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->set('search', 'no such post')
        ->assertSee('No posts match your search.');
});

test('a post can be deleted', function () {
    $post = Post::factory()->for($this->user)->create();

    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->call('delete', $post->id)
        ->assertDispatched('toast', message: 'Post deleted.', type: 'success')
        ->assertSee('You have no posts yet.');

    $this->assertModelMissing($post);
});

test('deleting the last post of the last page goes back to the previous page', function () {
    $oldest = Post::factory()->for($this->user)->create();
    $newest = Post::factory()->for($this->user)->count(10)->create()->last();

    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->call('nextPage')
        ->call('delete', $oldest->id)
        ->assertSetStrict('paginators.page', 1)
        ->assertSee($newest->title);
});

test('the post of another user cannot be deleted', function () {
    $post = Post::factory()->create();

    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->call('delete', $post->id)
        ->assertForbidden()
        ->assertNotDispatched('toast');

    $this->assertModelExists($post);
});

test('deleting a missing post is not found', function () {
    Livewire::actingAs($this->user)
        ->test('pages::posts.index')
        ->call('delete', 999)
        ->assertNotFound();
});

test('a post item calls delete on its parent', function () {
    $post = Post::factory()->for($this->user)->create(['title' => 'My own post']);

    Livewire::actingAs($this->user)
        ->test('post-item', ['post' => $post])
        ->assertSee('My own post')
        ->assertSeeHtml('wire:click="$parent.delete('.$post->id.')"');
});

test('a post item cannot show the post of another user', function () {
    Livewire::actingAs($this->user)
        ->test('post-item', ['post' => Post::factory()->create()])
        ->assertForbidden();
});

test('the post of a post item is locked', function () {
    $post = Post::factory()->for($this->user)->create();

    Livewire::actingAs($this->user)
        ->test('post-item', ['post' => $post])
        ->set('post', Post::factory()->create()->id);
})->throws(CannotUpdateLockedPropertyException::class);
