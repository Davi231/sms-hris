<?php

namespace App\Modules\Helpdesk;

use App\Modules\Config\Parameters;
use App\Support\Time\BusinessDate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * HLP-004: tenggat SLA dihitung menurut hari dan jam layanan (zona usaha). Nilai bawaan 24 jam x 7 hari; hari libur nasional belum
 * diperhitungkan. Jam layanan belum diputuskan client (TODO-DEC-07).
 */
class ServiceCalendar
{
    public function __construct(private readonly Parameters $parameters) {}

    public function due(CarbonInterface $from, ?int $hours): ?CarbonImmutable
    {
        if (! $hours) {
            return null;
        }

        $days = array_values(array_intersect(array_map('intval', (array) $this->parameters->get('hlp.sla_work_days')), range(1, 7))); // TODO-DEC-07
        $start = (int) $this->parameters->get('hlp.sla_day_start'); // TODO-DEC-07
        $end = (int) $this->parameters->get('hlp.sla_day_end'); // TODO-DEC-07

        if ($days === [] || $end <= $start) {
            return null; // kalender tidak sah: tidak menebak tenggat
        }

        $cursor = CarbonImmutable::instance($from)->setTimezone(BusinessDate::zone());
        $remaining = $hours * 60;

        while ($remaining > 0) {
            $open = $cursor->startOfDay()->addHours($start);
            $close = $cursor->startOfDay()->addHours($end);

            if (! in_array($cursor->dayOfWeekIso, $days, true) || $cursor->gte($close)) {
                $cursor = $cursor->startOfDay()->addDay()->addHours($start);

                continue;
            }

            $cursor = $cursor->lt($open) ? $open : $cursor;
            $take = min($remaining, (int) $cursor->diffInMinutes($close));

            if ($take <= 0) {
                $cursor = $cursor->startOfDay()->addDay()->addHours($start);

                continue;
            }

            $cursor = $cursor->addMinutes($take);
            $remaining -= $take;
        }

        return $cursor->setTimezone(config('app.timezone'));
    }
}
