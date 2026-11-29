<?php

namespace App\Policies;

use App\Models\Card;
use App\Models\User;

class CardPolicy
{
    /**
     * Any authenticated user may create cards on their own board.
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Only the owner may rename or move a card.
     */
    public function update(User $user, Card $card): bool
    {
        return $card->user_id === $user->id;
    }

    /**
     * Only the owner may delete a card.
     */
    public function delete(User $user, Card $card): bool
    {
        return $card->user_id === $user->id;
    }
}
