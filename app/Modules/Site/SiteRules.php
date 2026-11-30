<?php

namespace App\Modules\Site;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Site\Models\Region;
use App\Modules\Site\Models\Site;
use App\Modules\Site\Models\SiteGeofence;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Validasi isian site dan kebijakan lokasi. */
class SiteRules
{
    public function __construct(private readonly Parameters $parameters) {}

    /** @throws ValidationException */
    public function assertSite(Site $site): void
    {
        $errors = [];

        if (! $site->exists) {
            if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', (string) $site->code)) {
                $errors['code'] = __('site::site.errors.code');
            } elseif (Site::query()->where('code', $site->code)->exists()) {
                $errors['code'] = __('site::site.errors.code_taken');
            }
        }

        if ((string) $site->name === '' || mb_strlen($site->name) > 150) {
            $errors['name'] = __('site::site.errors.name');
        }

        if ((string) $site->address === '' || mb_strlen($site->address) > 500) {
            $errors['address'] = __('site::site.errors.address');
        }

        if (! array_key_exists((string) $site->timezone, Site::TIMEZONES)) {
            $errors['timezone'] = __('site::site.errors.timezone');
        }

        if ($site->region_id !== null && $site->isDirty('region_id') && ! Region::query()->whereKey($site->region_id)->where('is_active', true)->exists()) {
            $errors['region_id'] = __('site::site.errors.region');
        }

        if ($site->pic_user_id === null) {
            if ($site->status === 'active') {
                $errors['pic_user_id'] = __('site::site.errors.pic_required');
            }
        } elseif ($site->isDirty('pic_user_id') && ! User::query()->find($site->pic_user_id)?->isActive()) {
            $errors['pic_user_id'] = __('site::site.errors.pic');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Mode fixed wajib koordinat dan radius; mode mobile tanpa keduanya. Radius tidak punya nilai bawaan.
     * TODO-DEC-02: batas radius dan kebijakan lokasi mobile.
     *
     * @param  array<string, mixed>  $data
     * @return array{mode: string, latitude: ?float, longitude: ?float, radius_m: ?int, effective_from: Carbon}
     *
     * @throws ValidationException
     */
    public function geofence(array $data, Site $site): array
    {
        $errors = [];
        $mode = (string) ($data['mode'] ?? '');
        $fence = ['mode' => $mode, 'latitude' => null, 'longitude' => null, 'radius_m' => null];

        if (! in_array($mode, SiteGeofence::MODES, true)) {
            $errors['mode'] = __('site::site.errors.mode');
        }

        if ($mode === 'fixed') {
            foreach (['latitude' => 90, 'longitude' => 180] as $field => $limit) {
                $value = $data[$field] ?? null;

                if (! is_numeric($value) || abs((float) $value) > $limit) {
                    $errors[$field] = __('site::site.errors.'.$field);
                } else {
                    $fence[$field] = round((float) $value, 7);
                }
            }

            $min = (int) $this->parameters->get('site.geofence.radius_min_m'); // TODO-DEC-02
            $max = (int) $this->parameters->get('site.geofence.radius_max_m'); // TODO-DEC-02
            $radius = filter_var($data['radius_m'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

            if ($radius === false) {
                $errors['radius_m'] = __('site::site.errors.radius', ['min' => $min, 'max' => $max]);
            } else {
                $fence['radius_m'] = $radius;
            }
        }

        $from = null;
        $raw = (string) ($data['effective_from'] ?? '');

        try {
            $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) ? Carbon::createFromFormat('!Y-m-d', $raw) : null;
        } catch (Throwable) {
            $from = null;
        }

        if ($from === null || $from->toDateString() !== $raw) {
            $errors['effective_from'] = __('site::site.errors.date');
        } elseif ($raw < $site->today()) {
            $errors['effective_from'] = __('site::site.errors.date_past');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $fence + ['effective_from' => $from];
    }

    public static function reason(?string $reason): string
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('site::site.errors.reason_required')]);
        }

        return mb_substr($reason, 0, 500);
    }
}
