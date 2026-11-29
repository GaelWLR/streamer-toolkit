<?php

namespace App\Policies;

use App\Models\Series;
use App\Models\User;

class SeriesPolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function delete(User $user, Series $series): bool
    {
        return $this->view($user, $series);
    }

    public function update(User $user, Series $series): bool
    {
        return $this->view($user, $series);
    }

    public function view(User $user, Series $series): bool
    {
        return $series->user_id === $user->id;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }
}
