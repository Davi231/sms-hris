<?php

namespace App\Modules\Manpower;

use App\Models\User;
use App\Modules\Manpower\Models\ManpowerFill;
use App\Modules\Manpower\Models\ManpowerRequest;
use App\Modules\Organization\OrgGraph;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\QuotaReader;
use App\Modules\Site\Models\Site;
use App\Support\Locale\DateText;
use App\Support\Scope\AccessEvaluator;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Aturan permintaan tenaga, dipakai saat simpan, saat ajukan, dan sekali lagi saat disetujui. */
class ManpowerRules
{
    public const MAX_QUANTITY = 100000;

    public function __construct(
        private readonly OrgGraph $graph,
        private readonly QuotaReader $quotas,
        private readonly QuotaSlots $slots,
        private readonly FulfillmentReader $fulfillment,
        private readonly FillReader $fills,
        private readonly AccessEvaluator $evaluator,
    ) {}

    /**
     * Memeriksa permintaan. Bila melebihi kekurangan pada tanggal target (atau kuota belum dapat dihitung), butuh alasan overfill; $actor yang
     * memberikannya harus pemegang MAN.review. $actor null = pemeriksaan ulang (ajukan/setujui): alasan yang tersimpan sudah cukup.
     * Alasan yang tidak diperlukan dibuang.
     *
     * @throws ValidationException
     */
    public function assert(ManpowerRequest $request, ?User $actor): void
    {
        $errors = [];
        $project = Project::query()->find($request->project_id);
        $site = $request->site_id ? Site::query()->find($request->site_id) : null;
        $target = $request->target_date->toDateString();

        if ($project?->status !== 'active') {
            $errors['project_id'] = __('man::man.errors.project');
        } elseif ($target > $project->end_date->toDateString()) {
            $errors['target_date'] = __('man::man.errors.target_after_project', ['date' => DateText::date($project->end_date)]);
        }

        if ($target < ($site?->today() ?? BusinessDate::today())) {
            $errors['target_date'] = __('man::man.errors.target_past');
        }

        if ($request->quantity < 1 || $request->quantity > self::MAX_QUANTITY) {
            $errors['quantity'] = __('man::man.errors.quantity', ['max' => self::MAX_QUANTITY]);
        }

        if (trim((string) $request->reason) === '') {
            $errors['reason'] = __('man::man.errors.reason_required');
        }

        if ($this->graph->positionVersionOn($request->position_id, $request->target_date)?->is_active !== true) {
            $errors['position_id'] = __('man::man.errors.position');
        }

        if ($request->site_id !== null && ($site?->status !== 'active'
            || ! ProjectSite::query()->where('project_id', $request->project_id)->where('site_id', $request->site_id)->where('is_active', true)->exists())) {
            $errors['site_id'] = __('man::man.errors.site');
        }

        $lines = $project === null ? collect() : $this->quotas->linesOn($project->id, $request->target_date)->where('position_id', $request->position_id)->values();
        $mode = $this->slots->mode($lines);

        if ($mode === 'site' && $request->site_id === null) {
            $errors['site_id'] = __('man::man.errors.site_required');
        }

        if ($request->type === 'replacement') {
            $errors += $this->replacementErrors($request);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $available = $this->available($request, $project, $mode, $target);

        if ($available !== null && $request->quantity <= $available) {
            $request->overfill_reason = null;

            return;
        }

        $reason = trim((string) $request->overfill_reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['quantity' => $available === null ? __('man::man.errors.no_quota') : __('man::man.errors.over_shortage', ['available' => $available, 'date' => DateText::date($target)])]);
        }

        if ($actor !== null && ! $this->evaluator->simulate($actor, 'MAN.review', $request)->allowed) {
            throw ValidationException::withMessages(['overfill_reason' => __('man::man.errors.overfill_permission')]);
        }

        $request->overfill_reason = mb_substr($reason, 0, 500);
    }

    /** Kursi yang masih boleh diminta pada tanggal target: kekurangan dikurangi kursi permintaan lain yang terbuka. null = kuota belum dapat dihitung. */
    private function available(ManpowerRequest $request, Project $project, string $mode, string $target): ?int
    {
        $slot = $mode === 'project' ? null : $request->site_id;
        $line = $this->fulfillment->lines($project, $target)->first(fn (array $l) => $l['position_id'] === $request->position_id && $l['site_id'] === $slot);

        if ($line === null || $line['state'] !== 'ok') {
            return null;
        }

        $transfer = $request->type === 'replacement' ? [(int) $request->replaced_assignment_id] : [];
        $others = ManpowerRequest::query()->where('project_id', $project->id)->where('position_id', $request->position_id)->whereIn('status', ManpowerRequest::OPEN)
            ->when($slot !== null, fn ($q) => $q->where('site_id', $slot))->when($request->exists, fn ($q) => $q->where('id', '!=', $request->id))->get()
            // Kursi yang dipindahkan ke penggantian ini tidak lagi dipesan oleh permintaan asal.
            ->sum(fn (ManpowerRequest $other) => $this->fills->outstanding($other, $target, $other->id === $request->parent_request_id ? $transfer : []));

        return max(0, $line['shortage'] - $others);
    }

    /** @return array<string, string> */
    private function replacementErrors(ManpowerRequest $request): array
    {
        $parent = ManpowerRequest::query()->find($request->parent_request_id);
        $link = ManpowerFill::query()->where('request_id', $request->parent_request_id)->where('assignment_id', $request->replaced_assignment_id)->whereNull('unlinked_at')->with('assignment')->first();
        $gone = $link?->assignment;

        if ($parent === null || ! in_array($parent->getAttribute('status'), ['approved', 'closed'], true) || $gone === null || $gone->cancelled_at !== null) {
            return ['assignment_id' => __('man::man.errors.not_linked')];
        }

        if (ManpowerRequest::query()->where('replaced_assignment_id', $gone->id)->whereNotIn('status', ManpowerRequest::DEAD)->when($request->exists, fn ($q) => $q->where('id', '!=', $request->id))->exists()) {
            return ['assignment_id' => __('man::man.errors.already_replaced')];
        }

        if ($request->quantity !== 1) {
            return ['quantity' => __('man::man.errors.replacement_one')];
        }

        return $request->target_date->toDateString() <= $gone->end_date->toDateString()
            ? ['target_date' => __('man::man.errors.target_before_departure', ['date' => DateText::date($gone->end_date)])] : [];
    }

    public static function date(mixed $value): Carbon
    {
        $raw = is_string($value) ? $value : '';

        try {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) ? Carbon::createFromFormat('!Y-m-d', $raw) : null;
        } catch (Throwable) {
            $date = null;
        }

        if ($date === null || $date->toDateString() !== $raw) {
            throw ValidationException::withMessages(['target_date' => __('man::man.errors.date')]);
        }

        return $date;
    }

    public static function reason(?string $reason): string
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('man::man.errors.reason_required')]);
        }

        return mb_substr($reason, 0, 500);
    }
}
