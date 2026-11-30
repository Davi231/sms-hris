<?php

namespace App\Modules\Shift;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Shift\Models\ShiftEntry;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Draf yang akan diterbitkan: siap, diblokir (dengan alasan), dan tanggal lewat yang butuh persetujuan. */
class PublishPlanner
{
    public function __construct(private readonly ShiftScope $scope, private readonly ShiftPublisher $publisher, private readonly Parameters $parameters) {}

    /**
     * @param  array{from?: string, to?: string, site_id?: ?int, employee_id?: ?int}  $filter
     * @return array{from: string, to: string}
     */
    public function range(array $filter): array
    {
        $from = ShiftRules::date($filter['from'] ?? null, 'from');
        $to = ShiftRules::date($filter['to'] ?? null, 'to');
        $max = (int) $this->parameters->get('shf.max_range_days'); // TODO-DEC-02

        if ($to < $from || Carbon::parse($from)->diffInDays(Carbon::parse($to)) >= $max) {
            throw ValidationException::withMessages(['to' => __('shf::shf.errors.range', ['days' => $max])]);
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * @param  array{from?: string, to?: string, site_id?: ?int, employee_id?: ?int}  $filter
     * @param  list<string>  $permissions
     * @return Collection<int, ShiftEntry>
     */
    public function drafts(User $actor, array $filter, array $permissions, bool $lock = false): Collection
    {
        ['from' => $from, 'to' => $to] = $this->range($filter);

        return $this->scope->apply(ShiftEntry::query(), $actor, $permissions)->where('state', 'draft')->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->when((int) ($filter['site_id'] ?? 0) > 0, fn ($q) => $q->where('site_id', (int) $filter['site_id']))
            ->when((int) ($filter['employee_id'] ?? 0) > 0, fn ($q) => $q->where('employee_id', (int) $filter['employee_id']))
            ->orderBy('work_date')->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
    }

    /** Tanggal kerja yang sudah lewat menurut zona site. */
    public function isPast(ShiftEntry $entry): bool
    {
        return $entry->work_date->toDateString() < now($entry->timezone)->toDateString();
    }

    /**
     * @param  array{from?: string, to?: string, site_id?: ?int, employee_id?: ?int}  $filter
     * @return array{ready: Collection<int, ShiftEntry>, blocked: list<array{entry: ShiftEntry, errors: list<string>}>, past: Collection<int, ShiftEntry>, version: string}
     */
    public function preview(User $actor, array $filter): array
    {
        Gate::forUser($actor)->authorize('SHF.publish');
        $drafts = $this->drafts($actor, $filter, ['SHF.publish']);
        [$past, $current] = $drafts->partition(fn (ShiftEntry $e) => $this->isPast($e));

        return $this->publisher->split($current) + ['past' => $past->values(), 'version' => RecordVersion::of($drafts)];
    }
}
