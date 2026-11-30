<?php

namespace App\Modules\Career;

use App\Models\User;
use App\Modules\Career\Models\ApplicantProfile;
use App\Modules\Config\Parameters;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Aturan akses dan kelengkapan pelamar: hanya data milik sendiri. */
class CareerAccess
{
    public function __construct(private readonly Parameters $parameters) {}

    public function authorizeOwn(User $user, string $permission = 'CAR.apply'): void
    {
        Gate::forUser($user)->authorize($permission, new SimulatedResource(['owner_user_id' => $user->getKey()]));
    }

    public function consentVersion(): int
    {
        return (int) $this->parameters->get('car.consent_version'); // TODO-DEC-05
    }

    /** Profil yang boleh dipakai melamar: ada dan persetujuannya masih versi yang berlaku. */
    public function readyProfile(User $user): ?ApplicantProfile
    {
        $profile = ApplicantProfile::query()->where('user_id', $user->getKey())->first();

        return $profile !== null && $profile->consent_version >= $this->consentVersion() ? $profile : null;
    }

    /** @param array<string, mixed> $replace */
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('car::car.errors.'.$key, $replace)]);
    }
}
