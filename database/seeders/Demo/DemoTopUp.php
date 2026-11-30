<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Actions\PublishGeofence;
use App\Modules\Site\GeofenceReader;
use App\Modules\Site\Models\Site;

/** Data demo sudah ada: hanya memperpanjang jadwal sampai 30 hari ke depan, dan memindahkan titik site bila diminta. */
final class DemoTopUp
{
    public function __construct(private readonly DemoContext $demo) {}

    public function run(): void
    {
        $this->demo->now();
        $this->demo->site = Site::query()->where('code', DemoContext::SITE)->sole();
        $this->demo->project = Project::query()->where('code', 'DEMO-PRJ')->sole();

        foreach (array_keys(DemoContext::PEOPLE) as $username) {
            $user = User::query()->where('username', $username)->first();
            $employee = $user === null ? null : Employee::query()->where('user_id', $user->id)->where('status', 'active')->first();
            $placement = $employee === null ? null : Assignment::query()->where('employee_id', $employee->id)->where('site_id', $this->demo->site->id)->whereNull('cancelled_at')->covering($this->demo->day())->first();

            if ($placement !== null) {
                $this->demo->placements[$username] = $placement;
            }
        }

        (new DemoSchedule($this->demo))->fill($this->demo->today, $this->demo->today->addDays(30));
        $this->moveSite();
        $this->demo->console?->info('Data demo sudah ada: jadwal diperpanjang sampai '.$this->demo->day(30).'.');
    }

    private function moveSite(): void
    {
        if (! getenv('DEMO_LAT') || ! getenv('DEMO_LNG')) {
            return;
        }

        $at = DemoContext::location();
        $current = app(GeofenceReader::class)->on($this->demo->site->id, $this->demo->today);

        if ($current !== null && abs((float) $current->latitude - $at['latitude']) < 0.0000001 && abs((float) $current->longitude - $at['longitude']) < 0.0000001 && $current->radius_m === $at['radius']) {
            return;
        }

        app(PublishGeofence::class)->handle($this->demo->maker, $this->demo->site, ['mode' => 'fixed', 'latitude' => number_format($at['latitude'], 7, '.', ''), 'longitude' => number_format($at['longitude'], 7, '.', ''),
            'radius_m' => $at['radius'], 'effective_from' => $this->demo->day(), 'reason' => 'Titik uji dipindah (demo)'], $this->demo->key());
        $this->demo->console?->info('Titik site demo dipindah.');
    }
}
