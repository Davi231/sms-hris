<?php

namespace App\Modules\Project;

use App\Models\User;
use App\Modules\Client\ClientGate;
use App\Modules\Organization\OrgGraph;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ProjectQuota;
use App\Modules\Project\Models\ProjectSite;
use App\Modules\Project\Models\ServiceType;
use App\Support\Locale\DateText;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Aturan data proyek dan kuota, satu tempat (dipakai saat simpan, ajukan, dan sekali lagi saat disetujui). */
class ProjectRules
{
    public const MAX_QUOTA = 100000;

    public function __construct(private readonly ClientGate $clients, private readonly OrgGraph $graph, private readonly ProjectIntegrations $integrations) {}

    /** Isian dasar proyek (nama, tanggal, jenis layanan, PIC). @throws ValidationException */
    public function assertProject(Project $project, bool $checkClient): void
    {
        $errors = [];

        if (trim((string) $project->name) === '' || mb_strlen($project->name) > 150) {
            $errors['name'] = __('pro::pro.errors.name');
        }

        if ($project->end_date->lt($project->start_date)) {
            $errors['end_date'] = __('pro::pro.errors.period');
        }

        if (! ServiceType::query()->whereKey($project->service_type_id)->where('is_active', true)->exists()) {
            $errors['service_type_id'] = __('pro::pro.errors.service_type');
        }

        if ($project->pic_user_id !== null && ! User::query()->find($project->pic_user_id)?->isActive()) {
            $errors['pic_user_id'] = __('pro::pro.errors.pic');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($checkClient) {
            $this->clients->assertCanReceiveProjects($project->client_id); // UAT-CLI: klien non-Active tidak menerima proyek baru
        }
    }

    /** Kuota: nilai, posisi aktif di ORG, periode dalam proyek, bentrok tanggal, site tertaut. @param list<string> $statuses status versi lain yang dihitung */
    public function assertQuota(ProjectQuota $quota, array $statuses = ['active', 'in_review']): void
    {
        $errors = [];
        $project = Project::query()->findOrFail($quota->project_id);
        $from = $quota->effective_from;

        if ($quota->quota < 0 || $quota->quota > self::MAX_QUOTA) {
            $errors['quota'] = __('pro::pro.errors.quota', ['max' => self::MAX_QUOTA]);
        }

        if (! in_array($project->status, ['draft', 'in_review', 'active', 'returned'], true)) { // in_review: kuota boleh disahkan saat proyek menunggu aktivasi
            $errors['project'] = __('pro::pro.errors.project_locked');
        }

        if ($this->graph->positionVersionOn($quota->position_id, $from)?->is_active !== true) {
            $errors['position_id'] = __('pro::pro.errors.position');
        }

        if ($from->toDateString() < BusinessDate::today()) {
            $errors['effective_from'] = __('pro::pro.errors.date_past');
        } elseif ($from->lt($project->start_date) || $from->gt($project->end_date)) {
            $errors['effective_from'] = __('pro::pro.errors.quota_period');
        }

        $clash = ProjectQuota::query()->where('project_id', $quota->project_id)->where('slot_key', $quota->slot_key)->whereIn('status', $statuses)
            ->whereDate('effective_from', $from->toDateString())->when($quota->exists, fn ($q) => $q->where('id', '!=', $quota->id))->exists();

        if ($clash) {
            $errors['effective_from'] = __('pro::pro.errors.quota_clash', ['date' => DateText::date($from)]);
        }

        if ($quota->quota > 0 && $this->mixes($quota, $statuses)) {
            $errors['quota'] = __('pro::pro.errors.quota_mixed');
        }

        if ($quota->site_id !== null) {
            $linked = ProjectSite::query()->where('project_id', $quota->project_id)->where('site_id', $quota->site_id)->where('is_active', true)->exists();

            if (! $linked) {
                $errors['site_id'] = __('pro::pro.errors.site_not_linked');
            } elseif ($quota->quota > 0 && $this->integrations->siteDirectory()?->isActive($quota->site_id, $from) === false) {
                $errors['site_id'] = __('pro::pro.errors.site_inactive'); // SITE-004: hanya kuota 0 (menutup) yang masih boleh
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Keputusan pemilik proyek 2026-11-26 (TODO-DEC-01): kuota "semua site" dan kuota per site untuk jabatan yang sama tidak dicampur.
     * Cara lain dianggap dipakai bila versinya yang berlaku pada tanggal efektif, atau versi sesudahnya, bernilai lebih dari 0.
     *
     * @param  list<string>  $statuses
     */
    private function mixes(ProjectQuota $quota, array $statuses): bool
    {
        $from = $quota->effective_from->toDateString();

        return ProjectQuota::query()->where('project_id', $quota->project_id)->where('position_id', $quota->position_id)->whereIn('status', $statuses)
            ->when($quota->site_id === null, fn ($q) => $q->whereNotNull('site_id'), fn ($q) => $q->whereNull('site_id'))
            ->when($quota->exists, fn ($q) => $q->where('id', '!=', $quota->id))->orderBy('effective_from')->orderBy('version')->get()
            ->groupBy('slot_key')->contains(function ($versions) use ($from) {
                $current = $versions->last(fn (ProjectQuota $v) => $v->effective_from->toDateString() <= $from);

                return ($current?->quota ?? 0) > 0 || $versions->contains(fn (ProjectQuota $v) => $v->effective_from->toDateString() > $from && $v->quota > 0);
            });
    }

    public static function date(?string $date, string $field): Carbon
    {
        try {
            return Carbon::parse((string) $date)->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => __('pro::pro.errors.date')]);
        }
    }
}
