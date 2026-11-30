<?php

namespace App\Support\Scope;

use App\Models\User;
use Carbon\CarbonInterface;

/** Menentukan bawahan (scope "subordinates"). Diimplementasikan modul EMP/ORG (atasan bertanggal efektif). */
interface SubordinateResolver
{
    public function isSubordinate(User $manager, int $subjectUserId, CarbonInterface $on): bool;
}
