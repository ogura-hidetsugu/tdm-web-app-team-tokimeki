<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    protected function currentUser(): ?User
    {
        return Auth::user();
    }

    protected function currentGroup(): ?Group
    {
        return $this->currentUser()?->currentGroup();
    }

    protected function ensureCurrentGroup(): Group
    {
        $group = $this->currentGroup();
        abort_unless($group, 403);

        return $group;
    }
}
