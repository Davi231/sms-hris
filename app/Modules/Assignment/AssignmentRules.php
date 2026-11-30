<?php

namespace App\Modules\Assignment;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\OrgGraph;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\ProjectGate;
use App\Modules\Site\Models\Site;
use App\Support\Locale\DateText;
use App\Support\Scope\AccessEvaluator;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Aturan penempatan, dipakai saat memeriksa konflik dan sekali lagi saat menyimpan.
 * Cek bentrok JADWAL menyusul bersama SHF (EX-ASN). TODO-DEC-01: multi-penempatan dan tanggal mundur.
 */
class AssignmentRules
{
    public function __construct(
        private readonly Parameters $parameters,
        private readonly ProjectGate $projects,
        private readonly OrgGraph $graph,
        private readonly AccessEvaluator $evaluator,
        private readonly AssignmentAccess $access,
        private readonly AssignmentIntegrations $integrations,
    ) {}

    /** Isian menjadi objek penempatan (belum disimpan). @param array<string, mixed> $data @throws ValidationException */
    public function draft(array $data): Assignment
    {
        $dates = $errors = [];

        foreach (['start_date', 'end_date'] as $field) {
            try {
                $dates[$field] = self::date($data[$field] ?? null, $field);
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $reason = trim((string) ($data['reason'] ?? ''));

        return new Assignment($dates + [
            'employee_id' => (int) ($data['employee_id'] ?? 0), 'project_id' => (int) ($data['project_id'] ?? 0), 'site_id' => (int) ($data['site_id'] ?? 0),
            'position_id' => (int) ($data['position_id'] ?? 0), 'supervisor_user_id' => ((int) ($data['supervisor_user_id'] ?? 0)) ?: null,
            'location_mode' => (string) ($data['location_mode'] ?? 'site'), 'reason' => $reason === '' ? null : mb_substr($reason, 0, 500),
        ]);
    }

    /**
     * @param  list<int>  $ignore  penempatan yang tidak dihitung sebagai bentrok (asal mutasi)
     * @return array<string, string> catatan dari pemeriksa lain (mis. overfill_reason) untuk riwayat dan audit
     *
     * @throws ValidationException
     */
    public function assert(Assignment $row, User $actor, array $ignore = [], ?string $overfillReason = null): array
    {
        $errors = [];
        $employee = Employee::query()->find($row->employee_id);
        $site = Site::query()->find($row->site_id);
        $start = $row->start_date->toDateString();
        $end = $row->end_date->toDateString();

        if ($employee?->status !== 'active') {
            $errors['employee_id'] = __('asn::asn.errors.employee');
        }

        try {
            $project = $this->projects->assertCanReceiveAssignments($row->project_id, $row->start_date); // UAT-PRO

            if ($end > $project->end_date->toDateString()) {
                $errors['end_date'] = __('asn::asn.errors.end_after_project', ['date' => DateText::date($project->end_date)]);
            }
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }

        if ($end < $start) {
            $errors['end_date'] = __('asn::asn.errors.period');
        }

        if ($site?->status !== 'active' || ! ProjectSite::query()->where('project_id', $row->project_id)->where('site_id', $row->site_id)->where('is_active', true)->exists()) {
            $errors['site_id'] = __('asn::asn.errors.site');
        } elseif ($start < $this->earliestStart($site)) {
            $errors['start_date'] = __('asn::asn.errors.start_past', ['date' => DateText::date($this->earliestStart($site))]);
        }

        // Tanggal mundur (data lama): bila struktur pada tanggal mulai belum tercatat di sistem, jabatan dinilai menurut hari ini.
        $position = $this->graph->positionVersionOn($row->position_id, $row->start_date)
            ?? ($start < BusinessDate::today() ? $this->graph->positionVersionOn($row->position_id, BusinessDate::now()) : null);

        if ($position?->is_active !== true) {
            $errors['position_id'] = __('asn::asn.errors.position');
        }

        if ($row->supervisor_user_id !== null && (! User::query()->find($row->supervisor_user_id)?->isActive() || $employee?->user_id === $row->supervisor_user_id)) {
            $errors['supervisor_user_id'] = __('asn::asn.errors.supervisor');
        }

        if (! in_array($row->location_mode, Assignment::LOCATION_MODES, true)) {
            $errors['location_mode'] = __('asn::asn.errors.location_mode');
        }

        if ($end >= $start && ($overlaps = $this->overlaps($row, $actor, $ignore)) !== []) {
            $errors['start_date'] = array_merge((array) ($errors['start_date'] ?? []), $overlaps);
        }

        $ceiling = $end >= $start ? $this->integrations->check($row, $actor, $ignore, $overfillReason) : ['errors' => [], 'notes' => []];
        $errors += $ceiling['errors'];

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $ceiling['notes'];
    }

    /**
     * ASN-002: syarat mutasi. Penempatan asal masih berjalan atau terjadwal; tanggal berlaku setelah mulainya, tidak melewati akhirnya,
     * dan tidak lebih mundur dari yang diizinkan; harus ada yang berubah.
     *
     * @throws ValidationException
     */
    public function assertMutation(Assignment $current, Assignment $next): void
    {
        $today = $current->site->today();

        if ($current->cancelled_at !== null || $current->end_date->toDateString() < $today) {
            throw ValidationException::withMessages(['assignment' => __('asn::asn.errors.not_editable')]);
        }

        $effective = $next->start_date->toDateString();

        if ($effective <= $current->start_date->toDateString() || $effective > $current->end_date->toDateString() || $effective < $this->earliestStart($current->site)) {
            throw ValidationException::withMessages(['start_date' => __('asn::asn.errors.mutation_date', ['start' => DateText::date($current->start_date), 'end' => DateText::date($current->end_date)])]);
        }

        $changed = collect(['project_id', 'site_id', 'position_id', 'supervisor_user_id', 'location_mode'])->contains(fn ($field) => $next->{$field} !== $current->{$field});

        if (! $changed) {
            throw ValidationException::withMessages(['assignment' => __('asn::asn.errors.mutation_same')]);
        }
    }

    /**
     * ASN-003: bentrok periode dengan penempatan lain employee itu. Bila multi-penempatan diizinkan, hanya kembar (proyek, site, jabatan sama) yang ditolak.
     * Nama proyek dan site hanya disebut bila pelaku boleh melihat penempatan itu.
     *
     * @param  list<int>  $ignore
     * @return list<string>
     */
    public function overlaps(Assignment $row, User $actor, array $ignore = []): array
    {
        $multi = (bool) $this->parameters->get('asn.allow_multi_assignment'); // TODO-DEC-01

        return Assignment::query()->with(['project', 'site'])->where('employee_id', $row->employee_id)->whereNull('cancelled_at')
            ->whereNotIn('id', array_filter([...$ignore, $row->id]))
            ->whereDate('start_date', '<=', $row->end_date->toDateString())->whereDate('end_date', '>=', $row->start_date->toDateString())
            ->when($multi, fn ($q) => $q->where('project_id', $row->project_id)->where('site_id', $row->site_id)->where('position_id', $row->position_id))
            ->orderBy('start_date')->get()
            ->map(function (Assignment $other) use ($actor) {
                $visible = collect(['ASN.view', 'ASN.manage'])->contains(fn ($p) => $this->evaluator->simulate($actor, $p, $this->access->subject($other, $p))->allowed);
                $period = ['start' => DateText::date($other->start_date), 'end' => DateText::date($other->end_date)];

                return $visible
                    ? __('asn::asn.errors.overlap', $period + ['project' => $other->project->name, 'site' => $other->site->name])
                    : __('asn::asn.errors.overlap_hidden', $period);
            })->all();
    }

    /** Tanggal mulai paling awal: hari ini di zona site dikurangi kelonggaran tanggal mundur. */
    public function earliestStart(Site $site): string
    {
        return now($site->timezone)->subDays((int) $this->parameters->get('asn.backdate_max_days'))->toDateString(); // TODO-DEC-01
    }

    /** Tanggal selesai paling awal: sehari sebelum tanggal mulai paling awal ("diakhiri mulai hari ini" = kemarin). */
    public function earliestEnd(Site $site): string
    {
        return Carbon::parse($this->earliestStart($site))->subDay()->toDateString();
    }

    public static function date(mixed $value, string $field): Carbon
    {
        $raw = is_string($value) ? $value : '';

        try {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) ? Carbon::createFromFormat('!Y-m-d', $raw) : null;
        } catch (Throwable) {
            $date = null;
        }

        if ($date === null || $date->toDateString() !== $raw) {
            throw ValidationException::withMessages([$field => __('asn::asn.errors.date')]);
        }

        return $date;
    }

    public static function reason(?string $reason): string
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('asn::asn.errors.reason_required')]);
        }

        return mb_substr($reason, 0, 500);
    }
}
