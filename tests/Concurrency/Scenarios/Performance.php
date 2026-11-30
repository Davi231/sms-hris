<?php

namespace Tests\Concurrency\Scenarios;

use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Form\Models\FormAssignment;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Kpi\KpiCalculator;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Kpi\Models\KpiResult;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Work\Models\WorkReport;
use Illuminate\Support\Carbon;
use Tests\Concurrency\Race;
use Tests\Support\AssignmentFixtures as P;
use Tests\Support\FormFixtures as F;
use Tests\Support\KpiFixtures as K;
use Tests\Support\PerformanceFixtures as R;
use Tests\Support\ShiftFixtures as S;
use Tests\Support\WorkFixtures as W;

/** Skenario Fase 3: FRM, WRK, KPI, PER. Tiap skenario mengembalikan [lulus, hasil proses, keadaan]. */
final class Performance
{
    public function __construct(private readonly Race $race) {}

    /** @return array<string, callable(): array{bool, list<array<string, mixed>>, string}> */
    public function all(): array
    {
        $field = fn (FormTemplate $t, string $label) => ['op' => 'form-field', 'delay_after' => 'form_templates', 'user' => F::admin()->id, 'version' => F::draft($t)->id, 'data' => ['type' => 'text', 'label' => $label]];

        return $this->work() + $this->kpi() + $this->reviews() + [
            'F3 FRM: dua template dengan kode yang sama dibuat bersamaan' => function () {
                $code = 'KEMBAR'.random_int(1000, 999999);
                $job = fn () => ['op' => 'form-create', 'delay_after' => 'form_templates', 'user' => F::admin()->id, 'data' => ['code' => $code, 'name' => 'Laporan Uji']];
                $r = $this->race->run([$job(), $job()]);
                $count = FormTemplate::where('code', $code)->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "template {$count}"];
            },
            'F3 FRM: dua draf baru untuk satu template dibuat bersamaan' => function () {
                $template = F::published();
                $job = fn () => ['op' => 'form-draft', 'delay_after' => 'form_templates', 'user' => F::admin()->id, 'template' => $template->id];
                $r = $this->race->run([$job(), $job()]);
                $count = $template->versions()->where('status', 'draft')->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "draf {$count}"];
            },
            'F3 FRM: dua field ditambahkan bersamaan ke satu draf' => function () use ($field) {
                $template = F::template();
                $r = $this->race->run([$field($template, 'Catatan'), $field($template, 'Catatan')]);
                $fields = F::draft($template)->fields;
                $ok = $this->race->allOk($r) && $fields->pluck('key')->unique()->count() === 2 && $fields->pluck('position')->all() === [1, 2];

                return [$ok, $r, 'field '.$fields->count()];
            },
            'F3 FRM: terbit saat field ditambahkan ke draf yang sama' => function () use ($field) {
                $template = F::template();
                F::field($template);
                $draft = F::draft($template);
                $r = $this->race->run([
                    ['op' => 'form-publish', 'delay_after' => 'form_templates', 'user' => F::publisher()->id, 'version' => $draft->id, 'from' => S::day()],
                    ['wait' => 200000] + $field($template, 'Susulan'),
                ]);
                // Terbit lebih dulu: field susulan ditolak, versi terbit tidak berubah.
                $count = $draft->fresh()->fields->count();

                return [$this->race->noServerError($r) && $r[0]['status'] === 'ok' && $r[1]['status'] === 'validation' && $count === 1, $r, "field terbit {$count}"];
            },
            'F3 FRM: penugasan yang sama dibuat bersamaan' => function () {
                $template = F::published();
                $project = P::slot()['project'];
                $job = fn () => ['op' => 'form-assign', 'delay_after' => 'form_templates', 'user' => F::admin()->id, 'template' => $template->id,
                    'data' => ['target_type' => 'project', 'target_id' => $project->id, 'starts_on' => S::day(), 'ends_on' => null]];
                $r = $this->race->run([$job(), $job()]);
                $count = FormAssignment::where('template_id', $template->id)->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "penugasan {$count}"];
            },
        ];
    }

    /** @return array<string, callable(): array{bool, list<array<string, mixed>>, string}> */
    private function work(): array
    {
        $day = fn () => S::day();
        $save = fn (array $w, array $extra = []) => $extra + ['op' => 'wrk-save', 'delay_after' => 'employees', 'user' => $w['user']->id,
            'data' => ['template_id' => $w['template']->id, 'work_date' => $day(), 'answers' => ['catatan' => 'Bersamaan', 'penjualan' => '5']]];
        $ready = function (array $w) {
            $report = W::save($w)['report'];
            W::photos($w, $report, [W::photo(40), W::photo(41)]);

            return $report->fresh();
        };
        $decide = fn ($approval, string $decision) => ['op' => 'decide', 'delay_after' => 'approval_requests', 'approval' => $approval->id, 'user' => W::supervisor()->id, 'decision' => $decision];
        $approvalOf = fn (string $type, int $id) => ApprovalRequest::where('transaction_type', $type)->where('subject_id', $id)->latest('id')->firstOrFail();

        return [
            'F3 WRK: dua laporan baru untuk template dan tanggal yang sama disimpan bersamaan' => function () use ($save) {
                $w = W::worker();
                $r = $this->race->run([$save($w), $save($w)]);
                $count = WorkReport::where('employee_id', $w['employee']->id)->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "laporan {$count}"];
            },
            'F3 WRK: draf yang sama dikirim dua kali bersamaan' => function () use ($ready) {
                $w = W::worker();
                $report = $ready($w);
                $job = ['op' => 'wrk-submit', 'delay_after' => 'employees', 'user' => $w['user']->id, 'report' => $report->id];
                $r = $this->race->run([$job, $job]);
                $count = ApprovalRequest::where('transaction_type', 'wrk.report')->where('subject_id', $report->id)->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "pengajuan {$count}"];
            },
            'F3 WRK: dua unggahan foto bersamaan tidak melewati batas' => function () {
                $w = W::worker();
                $report = W::save($w)['report'];
                $job = fn (array $widths) => ['op' => 'wrk-photos', 'delay_after' => 'employees', 'user' => $w['user']->id, 'report' => $report->id, 'widths' => $widths];
                $r = $this->race->run([$job([40, 41]), $job([42, 43])]);
                $count = $report->fresh()->current()->photos()->count();

                return [$this->race->allOk($r) && $count === 3, $r, "foto {$count}"];
            },
            'F3 WRK: dua pemeriksa memutuskan bersamaan (setuju vs kembalikan)' => function () use ($ready, $decide, $approvalOf) {
                $w = W::worker();
                $report = $ready($w);
                W::submit($w, $report);
                $approval = $approvalOf('wrk.report', $report->id);
                $r = $this->race->run([$decide($approval, 'approve'), $decide($approval, 'return')]);
                $decisions = ApprovalDecision::where('request_id', $approval->id)->count();
                $fresh = $report->fresh();

                return [$this->race->oneWins($r) && $decisions === 1 && $fresh->getAttribute('status') === $fresh->current()->status, $r, "keputusan {$decisions}, status {$fresh->getAttribute('status')}"];
            },
            'F3 WRK: dikembalikan saat pemilik menyimpan revisi' => function () use ($ready, $save, $decide, $approvalOf) {
                $w = W::worker();
                $report = $ready($w);
                W::submit($w, $report);
                $r = $this->race->run([$decide($approvalOf('wrk.report', $report->id), 'return'), ['wait' => 200000] + $save($w, ['report' => $report->id])]);
                $fresh = $report->fresh();
                $expected = $r[1]['status'] === 'ok' ? ['draft', 2] : ['returned', 1];

                return [$this->race->noServerError($r) && $r[0]['status'] === 'ok' && [$fresh->getAttribute('status'), $fresh->revision] === $expected, $r, "status {$fresh->getAttribute('status')} revisi {$fresh->revision}"];
            },
            'F3 LINTAS: dua karyawan berbeda mengirim laporan bersamaan' => function () use ($ready) {
                $jobs = [];

                foreach ([W::worker(), W::worker()] as $w) {
                    $jobs[] = ['op' => 'wrk-submit', 'delay_after' => 'employees', 'user' => $w['user']->id, 'report' => $ready($w)->id];
                }

                $r = $this->race->run($jobs);

                return [$this->race->allOk($r), $r, 'dua kiriman'];
            },
        ];
    }

    /** @return array<string, callable(): array{bool, list<array<string, mixed>>, string}> */
    private function kpi(): array
    {
        $assign = function (array $workers, KpiTemplate $template) {
            $indicator = $template->activeVersion()->indicators->first();

            return ['op' => 'kpi-assign', 'delay_after' => 'kpi_templates', 'user' => K::admin()->id,
                'data' => ['template_id' => $template->id, 'period' => K::PERIOD, 'employee_ids' => array_map(fn (array $w) => $w['employee']->id, $workers), 'targets' => [$indicator->id => '100']]];
        };
        $closed = '2026-12-01 01:00:00';
        $job = fn (string $op, KpiAssessment $a, $user, array $extra = []) => $extra + ['op' => $op, 'now' => $closed, 'delay_after' => 'employees', 'user' => $user->id, 'assessment' => $a->id];

        return [
            'F3 KPI: satu karyawan ditetapkan dua template untuk bulan yang sama bersamaan' => function () use ($assign) {
                $w = K::worker();
                $r = $this->race->run([$assign([$w], K::template()), $assign([$w], K::template())]);
                $count = KpiAssessment::where('employee_id', $w['employee']->id)->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "penilaian {$count}"];
            },
            'F3 KPI: dua penetapan massal dengan urutan karyawan berlawanan' => function () use ($assign) {
                [$a, $b] = [K::worker(), K::worker()];
                $r = $this->race->run([$assign([$a, $b], K::template()), $assign([$b, $a], K::template())]);
                $count = KpiAssessment::whereIn('employee_id', [$a['employee']->id, $b['employee']->id])->count();

                return [$this->race->oneWins($r) && $count === 2, $r, "penilaian {$count}"];
            },
            'F3 KPI: template dipensiunkan saat target ditetapkan' => function () use ($assign) {
                $w = K::worker();
                $template = K::template();
                $r = $this->race->run([['op' => 'kpi-retire', 'delay_after' => 'kpi_templates', 'user' => K::admin()->id, 'template' => $template->id], ['wait' => 200000] + $assign([$w], $template)]);
                $count = KpiAssessment::where('template_id', $template->id)->count();

                return [$this->race->noServerError($r) && $r[0]['status'] === 'ok' && $r[1]['status'] === 'validation' && $count === 0, $r, "penilaian {$count}"];
            },
            'F3 KPI: dua perhitungan bersamaan menghasilkan satu revisi' => function () use ($job, $closed) {
                $w = K::worker();
                $a = K::assign($w, K::template());
                Carbon::setTestNow($closed);
                K::input($a, 0, 80);
                $r = $this->race->run([$job('kpi-calculate', $a, K::admin()), $job('kpi-calculate', $a, K::admin())]);
                $count = KpiResult::where('assessment_id', $a->id)->count();

                return [$this->race->allOk($r) && $count === 1 && $a->fresh()->revision === 1, $r, "hasil {$count}"];
            },
            'F3 KPI: nilai diubah saat hasil diajukan' => function () use ($job) {
                $a = K::ready(K::worker(), 80);
                $input = $job('kpi-input', $a, K::admin(), ['indicator' => K::indicatorOf($a)->id, 'data' => ['kind' => 'actual', 'value' => '99', 'note' => 'Bersamaan']]);
                $r = $this->race->run([$job('kpi-submit', $a, K::admin()), $input]);
                $a = $a->fresh();
                $fresh = app(KpiCalculator::class)->build($a);
                $stored = $a->latestResult();
                $same = KpiCalculator::fingerprint($fresh['lines'], $fresh['total']) === KpiCalculator::fingerprint($stored->lines, $stored->total);
                // Diajukan lebih dulu: isian ditolak dan hasil yang diajukan sama dengan datanya. Isian lebih dulu: pengajuan ditolak.
                $consistent = $a->getAttribute('status') === 'in_review' ? $same && $stored->status === 'submitted' : $stored->status === 'draft';

                return [$this->race->oneWins($r) && $consistent, $r, "status {$a->getAttribute('status')}"];
            },
            'F3 KPI: dua peninjau memutuskan bersamaan' => function () use ($closed) {
                $a = K::ready(K::worker(), 80);
                K::submit($a);
                $approval = ApprovalRequest::where('transaction_type', 'kpi.result')->where('subject_id', $a->id)->sole();
                $base = ['op' => 'decide', 'now' => $closed, 'delay_after' => 'approval_requests', 'approval' => $approval->id];
                $r = $this->race->run([$base + ['user' => K::reviewer()->id, 'decision' => 'approve'], $base + ['user' => K::reviewer()->id, 'decision' => 'return']]);
                $decisions = ApprovalDecision::where('request_id', $approval->id)->count();
                $a = $a->fresh();

                return [$this->race->oneWins($r) && $decisions === 1 && $a->getAttribute('status') === $a->latestResult()->status, $r, "keputusan {$decisions}, status {$a->getAttribute('status')}"];
            },
        ];
    }

    /** @return array<string, callable(): array{bool, list<array<string, mixed>>, string}> */
    private function reviews(): array
    {
        $closed = '2026-12-01 01:00:00';
        $job = fn (string $op, int $review, $user, array $extra = []) => $extra + ['op' => $op, 'now' => $closed, 'delay_after' => 'employees', 'user' => $user->id, 'review' => $review];
        $submitted = function () {
            $review = R::create([R::finalKpi(R::worker())]);
            R::submit($review);

            return $review->fresh();
        };

        return [
            'F3 PER: dua penilaian dibuat dari KPI yang sama bersamaan' => function () use ($closed) {
                $a = R::finalKpi(R::worker());
                $base = ['op' => 'per-create', 'now' => $closed, 'delay_after' => 'employees', 'assessment' => $a->id];
                $r = $this->race->run([$base + ['user' => R::admin()->id], $base + ['user' => R::admin()->id]]);
                $count = PerformanceReview::where('kpi_assessment_id', $a->id)->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "penilaian {$count}"];
            },
            'F3 PER: dua atasan mengirim review bersamaan' => function () use ($submitted, $job) {
                $review = $submitted();
                $r = $this->race->run([$job('per-assess', $review->id, R::supervisor()), $job('per-assess', $review->id, R::supervisor())]);
                $count = ApprovalRequest::where('transaction_type', 'per.review')->where('subject_id', $review->id)->count();

                return [$this->race->oneWins($r) && $count === 1, $r, "pengajuan {$count}"];
            },
            'F3 PER: dua penyetuju memutuskan bersamaan' => function () use ($closed) {
                $review = R::reviewed(R::worker());
                $approval = ApprovalRequest::where('transaction_type', 'per.review')->where('subject_id', $review->id)->sole();
                $base = ['op' => 'decide', 'now' => $closed, 'delay_after' => 'approval_requests', 'approval' => $approval->id];
                $r = $this->race->run([$base + ['user' => R::hr()->id, 'decision' => 'approve'], $base + ['user' => R::hr()->id, 'decision' => 'return']]);
                $decisions = ApprovalDecision::where('request_id', $approval->id)->count();
                $review = $review->fresh();
                $revisions = $review->versions()->count();
                $consistent = $review->getAttribute('status') === 'approved' ? $revisions === 1 : ($review->getAttribute('status') === 'returned' && $revisions === 2);

                return [$this->race->oneWins($r) && $decisions === 1 && $consistent, $r, "keputusan {$decisions}, status {$review->getAttribute('status')}, revisi {$revisions}"];
            },
            'F3 PER: hasil dipublikasikan dua kali bersamaan' => function () use ($job) {
                $review = R::reviewed(R::worker());
                R::decide($review);
                $r = $this->race->run([$job('per-publish', $review->id, R::hr()), $job('per-publish', $review->id, R::hr())]);
                $messages = InboxMessage::where('event_key', 'per.review.published')->where('link_route', 'per.mine')->where('recipient_id', $review->employee->user_id)->count();

                return [$this->race->oneWins($r) && $messages === 1 && $review->fresh()->published_revision === 1, $r, "notifikasi {$messages}"];
            },
            'F3 PER: revisi baru dibuka saat hasil dipublikasikan' => function () use ($job) {
                $review = R::reviewed(R::worker());
                R::decide($review);
                $r = $this->race->run([$job('per-publish', $review->id, R::hr()), $job('per-revise', $review->id, R::admin())]);
                $review = $review->fresh();
                // Terbit lebih dulu: revisi 2 draf dan revisi 1 tetap terbit. Revisi lebih dulu: publikasi ditolak.
                $expected = $r[0]['status'] === 'ok' ? ['draft', 2, 1] : ['draft', 2, null];

                return [$this->race->noServerError($r) && $r[1]['status'] === 'ok' && [$review->getAttribute('status'), $review->revision, $review->published_revision] === $expected, $r, "revisi {$review->revision}, terbit {$review->published_revision}"];
            },
            'F3 LINTAS: KPI dibuka lagi saat penilaian dipublikasikan' => function () use ($job, $closed) {
                $review = R::reviewed(R::worker());
                R::decide($review);
                $reopen = ['op' => 'kpi-reopen', 'now' => $closed, 'delay_after' => 'employees', 'user' => K::admin()->id, 'assessment' => $review->kpi_assessment_id];
                $r = $this->race->run([$job('per-publish', $review->id, R::hr()), $reopen]);
                $review = $review->fresh();
                $published = $r[0]['status'] === 'ok';

                return [$this->race->noServerError($r) && $r[1]['status'] === 'ok' && $review->getAttribute('status') === ($published ? 'published' : 'approved'), $r, "status {$review->getAttribute('status')}"];
            },
        ];
    }
}
