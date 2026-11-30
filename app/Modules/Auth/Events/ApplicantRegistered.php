<?php

namespace App\Modules\Auth\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class ApplicantRegistered
{
    use Dispatchable;

    public function __construct(public readonly User $user) {}
}
