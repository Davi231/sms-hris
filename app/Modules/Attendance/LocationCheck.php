<?php

namespace App\Modules\Attendance;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Config\Parameters;
use App\Modules\Site\GeofenceReader;
use Illuminate\Support\Carbon;

/**
 * ATT-002: posisi dibandingkan dengan kebijakan lokasi site yang berlaku pada tanggal kerja. Penempatan atau site mode `mobile` direkam tanpa cek
 * radius. TODO-DEC-02: akurasi minimum (bawaan tidak diterapkan) dan kebijakan mobile.
 */
class LocationCheck
{
    private const EARTH_METERS = 6371000;

    public function __construct(private readonly GeofenceReader $fences, private readonly Parameters $parameters) {}

    /** @param array<string, mixed> $data @return array{latitude: float, longitude: float, accuracy: ?int}|null null = lokasi tidak ada atau tidak sah */
    public function read(array $data): ?array
    {
        [$lat, $lng, $accuracy] = [$data['latitude'] ?? null, $data['longitude'] ?? null, $data['accuracy'] ?? null];

        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return null;
        }

        return ['latitude' => (float) $lat, 'longitude' => (float) $lng, 'accuracy' => is_numeric($accuracy) && $accuracy >= 0 ? (int) round(min((float) $accuracy, 1000000)) : null];
    }

    /**
     * @param  array{latitude: float, longitude: float, accuracy: ?int}  $at
     * @return array{result: string, distance: ?int, geofence_id: ?int, radius: ?int, exceptions: list<string>}
     */
    public function check(Assignment $placement, string $workDate, array $at): array
    {
        $fence = $this->fences->on($placement->site_id, Carbon::parse($workDate));
        $mobile = $placement->location_mode === 'mobile' || $fence?->mode === 'mobile';
        $result = ['result' => 'mobile', 'distance' => null, 'geofence_id' => $fence?->id, 'radius' => null, 'exceptions' => []];

        if (! $mobile) {
            // Site berjadwal wajib punya kebijakan lokasi; bila tidak ada, kejadian ditinjau, bukan dianggap di dalam radius.
            $distance = $fence === null ? null : (int) round(self::distance((float) $fence->latitude, (float) $fence->longitude, $at['latitude'], $at['longitude']));
            $inside = $distance !== null && $distance <= $fence->radius_m;
            $result = ['result' => $inside ? 'inside' : 'outside', 'distance' => $distance, 'geofence_id' => $fence?->id, 'radius' => $fence?->radius_m,
                'exceptions' => $inside ? [] : ['outside_radius']];
        }

        $limit = (int) $this->parameters->get('att.max_accuracy_m'); // TODO-DEC-02

        if ($limit > 0 && ($at['accuracy'] === null || $at['accuracy'] > $limit)) {
            $result['exceptions'][] = 'low_accuracy';
        }

        return $result;
    }

    /** Jarak garis lurus (haversine) dalam meter. */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 2 * self::EARTH_METERS * asin(min(1.0, sqrt($a)));
    }
}
