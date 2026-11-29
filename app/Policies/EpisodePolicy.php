<?php

namespace App\Policies;

use App\Models\Episode;
use App\Models\User;

class EpisodePolicy
{
    public function delete(User $user, Episode $episode): bool
    {
        return $this->view($user, $episode);
    }

    public function update(User $user, Episode $episode): bool
    {
        return $this->view($user, $episode);
    }

    public function view(User $user, Episode $episode): bool
    {
        return $episode->series->user_id === $user->id;
    }
}
