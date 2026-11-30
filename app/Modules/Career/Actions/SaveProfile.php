<?php

namespace App\Modules\Career\Actions;

use App\Models\User;
use App\Modules\Career\CareerAccess;
use App\Modules\Career\Models\ApplicantProfile;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\DB;

/** CAR-002: simpan profil dan persetujuan privasi (versi dan waktunya dicatat). */
class SaveProfile
{
    use Idempotent;

    public function __construct(private readonly CareerAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{name?: mixed, phone?: mixed, city?: mixed, last_education?: mixed, experience?: mixed, consent?: mixed} $data */
    public function handle(User $actor, array $data, string $idempotencyKey): ?ApplicantProfile
    {
        $this->access->authorizeOwn($actor);

        $result = null;

        $this->once('car.profile.'.$idempotencyKey, function () use ($actor, $data, &$result) {
            DB::table('users')->where('id', $actor->getKey())->lockForUpdate()->first(); // induk: satu profil per akun
            $text = function (string $key, int $max) use ($data) {
                $value = trim((string) ($data[$key] ?? ''));

                if ($value === '' || mb_strlen($value) > $max) {
                    CareerAccess::fail($key, 'required', ['max' => $max]);
                }

                return $value;
            };
            $name = $text('name', 150);
            $values = ['phone' => $text('phone', 30), 'city' => $text('city', 100), 'last_education' => $text('last_education', 150)];

            if (! preg_match('/^\+?[0-9][0-9 -]{7,19}$/', $values['phone'])) {
                CareerAccess::fail('phone', 'phone');
            }

            $experience = trim((string) ($data['experience'] ?? ''));

            if (empty($data['consent'])) {
                CareerAccess::fail('consent', 'consent');
            }

            $profile = ApplicantProfile::query()->updateOrCreate(['user_id' => $actor->getKey()], $values + [
                'experience' => $experience === '' ? null : mb_substr($experience, 0, 3000), 'consent_version' => $this->access->consentVersion(), 'consented_at' => now(),
            ]);
            $actor->forceFill(['name' => $name])->save();
            $this->audit->record('career.profile.saved', actor: $actor, object: $profile, metadata: ['consent_version' => $profile->consent_version]);

            $result = $profile->fresh();
        });

        return $result;
    }
}
