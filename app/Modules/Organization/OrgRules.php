<?php

namespace App\Modules\Organization;

use App\Models\User;
use App\Modules\Organization\Models\OrgPositionVersion;
use App\Modules\Organization\Models\OrgSupervisorLink;
use App\Modules\Organization\Models\OrgUnitVersion;
use App\Support\Locale\DateText;
use App\Support\Time\BusinessDate;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Aturan struktur organisasi, satu tempat (dipakai saat simpan, ajukan, dan SEKALI LAGI saat disetujui):
 * siklus hierarki (unit dan atasan, juga pada tanggal efektif mendatang), kedalaman, bentrok tanggal, rujukan.
 * Pemeriksaan menghitung versi berstatus $statuses selain kandidat itu sendiri.
 */
class OrgRules
{
    public function __construct(private readonly OrgGraph $graph, private readonly OrgReferences $references) {}

    /** @throws ValidationException */
    public function assertChange(Model $change, array $statuses = OrgGraph::PENDING): void
    {
        $errors = match (true) {
            $change instanceof OrgUnitVersion => $this->unit($change, $statuses),
            $change instanceof OrgPositionVersion => $this->position($change, $statuses),
            $change instanceof OrgSupervisorLink => $this->supervisor($change, $statuses),
            default => [],
        };

        if ($errors !== []) {
            throw ValidationException::withMessages(['change' => array_values(array_unique($errors))]);
        }
    }

    /** @return list<string> */
    private function unit(OrgUnitVersion $v, array $statuses): array
    {
        $errors = [];
        $from = $v->effective_from;

        if (trim((string) $v->name) === '' || mb_strlen($v->name) > 120) {
            $errors[] = __('org::org.errors.name');
        }

        $errors = array_merge($errors, $this->dateErrors($from), $this->conflict(OrgUnitVersion::query()->where('unit_id', $v->unit_id), $v, $from, $statuses));

        if ($v->parent_unit_id !== null) {
            if ($v->parent_unit_id === $v->unit_id) {
                $errors[] = __('org::org.errors.unit_cycle');
            } elseif (! $this->graph->unitVersionOn($v->parent_unit_id, $from, $statuses, $v->id)?->is_active) {
                $errors[] = __('org::org.errors.parent_inactive');
            } else {
                foreach ($this->timeline(OrgUnitVersion::query(), $from, $statuses, $v->id) as $at) {
                    // Versi milik unit yang sama yang lebih baru menggantikan kandidat pada tanggal itu.
                    if ($this->supersededByOwn(OrgUnitVersion::query()->where('unit_id', $v->unit_id), $v->id, $from, $at, $statuses)) {
                        continue;
                    }

                    $chain = $this->graph->ancestors($v->parent_unit_id, $at, $statuses, [$v->unit_id => $v->parent_unit_id]);
                    array_unshift($chain, $v->parent_unit_id);

                    if (in_array($v->unit_id, $chain, true)) {
                        $errors[] = __('org::org.errors.unit_cycle');
                        break;
                    }

                    if (count($chain) + 1 > $this->graph->maxDepth()) {
                        $errors[] = __('org::org.errors.too_deep', ['max' => $this->graph->maxDepth()]);
                        break;
                    }
                }
            }
        }

        if (! $v->is_active) {
            $children = $this->graph->unitsOn($from, $statuses)->filter(fn ($c) => $c->parent_unit_id === $v->unit_id && $c->is_active && $c->id !== $v->id);
            $positions = $this->graph->positionsOn($from, $statuses)->filter(fn ($p) => $p->unit_id === $v->unit_id && $p->is_active);

            if ($children->isNotEmpty() || $positions->isNotEmpty() || $this->references->count('unit', $v->unit_id, $from) > 0) {
                $errors[] = __('org::org.errors.still_referenced');
            }
        }

        return $errors;
    }

    /** @return list<string> */
    private function position(OrgPositionVersion $v, array $statuses): array
    {
        $errors = [];
        $from = $v->effective_from;

        if (trim((string) $v->name) === '' || mb_strlen($v->name) > 120) {
            $errors[] = __('org::org.errors.name');
        }

        if ($v->level < 1 || $v->level > 99) {
            $errors[] = __('org::org.errors.level');
        }

        $errors = array_merge($errors, $this->dateErrors($from), $this->conflict(OrgPositionVersion::query()->where('position_id', $v->position_id), $v, $from, $statuses));

        if ($v->is_active && ! $this->graph->unitVersionOn($v->unit_id, $from, $statuses)?->is_active) {
            $errors[] = __('org::org.errors.unit_inactive');
        }

        if (! $v->is_active && $this->references->count('position', $v->position_id, $from) > 0) {
            $errors[] = __('org::org.errors.still_referenced');
        }

        return $errors;
    }

    /** @return list<string> */
    private function supervisor(OrgSupervisorLink $l, array $statuses): array
    {
        $errors = [];
        $from = $l->effective_from;
        $subject = User::query()->find($l->subject_user_id);
        $supervisor = $l->supervisor_user_id ? User::query()->find($l->supervisor_user_id) : null;

        if ($subject === null || ! $subject->isActive() || ($l->supervisor_user_id !== null && ($supervisor === null || ! $supervisor->isActive()))) {
            $errors[] = __('org::org.errors.person');
        }

        $errors = array_merge($errors, $this->dateErrors($from), $this->conflict(OrgSupervisorLink::query()->where('subject_user_id', $l->subject_user_id), $l, $from, $statuses));

        if ($l->supervisor_user_id === $l->subject_user_id) {
            $errors[] = __('org::org.errors.self_supervisor');

            return $errors;
        }

        if ($l->supervisor_user_id !== null) {
            foreach ($this->timeline(OrgSupervisorLink::query(), $from, $statuses, $l->id) as $at) {
                if ($this->supersededByOwn(OrgSupervisorLink::query()->where('subject_user_id', $l->subject_user_id), $l->id, $from, $at, $statuses)) {
                    continue;
                }

                $x = $l->supervisor_user_id;
                $steps = 0;

                while ($x !== null) {
                    if ($x === $l->subject_user_id) {
                        $errors[] = __('org::org.errors.supervisor_cycle');
                        break 2;
                    }

                    if (++$steps > $this->graph->maxDepth()) {
                        $errors[] = __('org::org.errors.too_deep', ['max' => $this->graph->maxDepth()]);
                        break 2;
                    }

                    $x = $this->graph->supervisorOn($x, $at, $statuses);
                }
            }
        }

        return $errors;
    }

    /** @return list<string> */
    private function dateErrors(CarbonInterface $from): array
    {
        return $from->toDateString() < BusinessDate::today() ? [__('org::org.errors.date_past')] : [];
    }

    /** @return list<string> */
    private function conflict($query, Model $self, CarbonInterface $from, array $statuses): array
    {
        $exists = $query->whereIn('status', $statuses)->whereDate('effective_from', $from->toDateString())->when($self->getKey(), fn ($q) => $q->where('id', '!=', $self->getKey()))->exists();

        return $exists ? [__('org::org.errors.date_conflict', ['date' => DateText::date($from)])] : [];
    }

    /** Titik waktu yang perlu diperiksa: tanggal efektif kandidat dan setiap tanggal efektif versi lain sesudahnya. @return list<CarbonInterface> */
    private function timeline($query, CarbonInterface $from, array $statuses, ?int $excludeId): array
    {
        $dates = $query->whereIn('status', $statuses)->whereDate('effective_from', '>', $from->toDateString())->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->distinct()->orderBy('effective_from')->pluck('effective_from')->map(fn ($d) => Carbon::parse($d)->startOfDay())->all();

        return array_merge([$from->copy()->startOfDay()], $dates);
    }

    private function supersededByOwn($ownQuery, ?int $selfId, CarbonInterface $from, CarbonInterface $at, array $statuses): bool
    {
        return $ownQuery->whereIn('status', $statuses)->whereDate('effective_from', '>', $from->toDateString())->whereDate('effective_from', '<=', $at->toDateString())
            ->when($selfId, fn ($q) => $q->where('id', '!=', $selfId))->exists();
    }
}
