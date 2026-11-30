<?php

namespace App\Modules\Organization;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Support\Scope\SubordinateResolver;
use Carbon\CarbonInterface;

/** Scope `subordinates`: bawahan = orang yang rantai atasannya (pada tanggal itu) melewati pengguna. Langsung saja bila parameter transitif mati (TODO-DEC-01). */
class OrgSubordinateResolver implements SubordinateResolver
{
    public function __construct(private readonly OrgGraph $graph, private readonly Parameters $parameters) {}

    public function isSubordinate(User $manager, int $subjectUserId, CarbonInterface $on): bool
    {
        $transitive = (bool) $this->parameters->get('org.subordinates_transitive');
        $current = $subjectUserId;

        for ($i = 0; $i < $this->graph->maxDepth(); $i++) {
            $current = $this->graph->supervisorOn($current, $on);

            if ($current === null) {
                return false;
            }

            if ($current === $manager->getKey()) {
                return true;
            }

            if (! $transitive) {
                return false;
            }
        }

        return false;
    }
}
