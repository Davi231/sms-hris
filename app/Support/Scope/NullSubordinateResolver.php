<?php

namespace App\Support\Scope;

use App\Models\User;
use Carbon\CarbonInterface;

/** TODO EMP/ORG: ganti dengan resolver berbasis relasi atasan. Sampai itu ada, scope bawahan menolak (default deny). */
class NullSubordinateResolver implements SubordinateResolver
{
    public function isSubordinate(User $manager, int $subjectUserId, CarbonInterface $on): bool
    {
        return false;
    }
}
