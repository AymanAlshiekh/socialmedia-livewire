<?php

use App\Models\Post;
use App\Models\User;

test('only the owner can view, update and delete a post', function (string $ability) {
    $post = Post::factory()->create();

    expect($post->user->can($ability, $post))->toBeTrue()
        ->and(User::factory()->create()->can($ability, $post))->toBeFalse();
})->with(['view', 'update', 'delete']);

test('any user can create posts', function () {
    expect(User::factory()->create()->can('create', Post::class))->toBeTrue();
});

test('deleting a user deletes their posts', function () {
    $post = Post::factory()->create();

    $post->user->delete();

    $this->assertModelMissing($post);
});
