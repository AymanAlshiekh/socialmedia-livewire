<?php

namespace App\Models;

use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['title', 'body'])] // `user_id` is never fillable: ownership only comes from $user->posts().
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    /**
     * Get the user that owns the post.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Limit the query to posts whose title or body contains the given term.
     *
     * The two conditions are grouped in a closure so that the OR can never escape the caller's
     * `user_id = ?` constraint and leak other users' posts. Eloquent also groups an OR added by
     * a local scope, but the same two lines written inline in a query would not be grouped.
     *
     * @param  Builder<Post>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        // `%` and `_` are LIKE wildcards. They are escaped with `!` so they are searched literally,
        // and declared with ESCAPE because SQLite has no default escape character.
        $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        $query->where(
            fn (Builder $query) => $query
                ->whereRaw("lower(title) like lower(?) escape '!'", [$pattern])
                ->orWhereRaw("lower(body) like lower(?) escape '!'", [$pattern])
        );
    }
}
