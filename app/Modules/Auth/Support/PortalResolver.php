<?php

namespace App\Modules\Auth\Support;

use App\Models\User;
use App\Support\Scope\AccessEvaluator;

/** Menentukan portal dan halaman tujuan dari hak yang berlaku (bukan dari tebakan role). */
class PortalResolver
{
    /** Urutan prioritas bila seorang user memegang lebih dari satu portal. */
    private const PORTALS = [
        'PORTAL.management' => ['management', 'management.home'],
        'PORTAL.employee' => ['employee', 'employee.home'],
        'PORTAL.client' => ['client', 'cpt.home'],
        'PORTAL.career' => ['career', 'career.account'],
    ];

    public function __construct(private readonly AccessEvaluator $evaluator) {}

    /** @return 'management'|'employee'|'client'|'career'|null */
    public function portalFor(?User $user): ?string
    {
        return $this->match($user)[0] ?? null;
    }

    public function homeFor(?User $user): string
    {
        $match = $this->match($user);

        return $match ? route($match[1]) : route('login.no-access');
    }

    /** @return array{0: string, 1: string}|null  portal klien (P2) didahulukan atas career */
    private function match(?User $user): ?array
    {
        if ($user !== null) {
            foreach (self::PORTALS as $permission => $target) {
                if ($this->evaluator->grantsFor($user, $permission) !== []) {
                    return $target;
                }
            }
        }

        return null;
    }
}
