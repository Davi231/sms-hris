<?php

namespace App\Modules\Ess;

use App\Models\User;
use App\Modules\Contract\Http\Controllers\MyContractController;
use App\Modules\Contract\Models\Contract;
use App\Modules\Document\Models\Document;
use App\Modules\Employee\Models\Employee;
use App\Modules\Kpi\Models\KpiAssessment;
use App\Modules\Payroll\Models\PayResult;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Performance\Models\PerformanceReview;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** ESS-003: slip, kontrak, dan penilaian yang sudah diterbitkan, serta berkas milik sendiri. Tanpa nominal di daftar. */
class MyDocuments
{
    /** @return list<array{key: string, items: list<array{title: string, note: ?string, href: ?string}>}> */
    public function sections(User $user, Employee $employee): array
    {
        $own = new SimulatedResource(['owner_user_id' => $user->getKey()]);
        $allows = fn (string $permission) => Gate::forUser($user)->allows($permission, $own);
        $item = fn (string $title, ?string $note, ?string $href) => compact('title', 'note', 'href');
        $sections = [];

        if ($allows('PAY.view')) {
            $sections[] = ['key' => 'payslip', 'items' => PayResult::query()->where('employee_id', $employee->id)->where('status', 'ok')
                ->whereIn('period_id', PayrollPeriod::query()->whereNotNull('published_at')->select('id'))->with('period')->orderByDesc('period_id')->limit(12)->get()
                ->map(fn (PayResult $r) => $item($r->period->code, null, route('pay.mine.show', $r)))->all()];
        }

        if ($allows('CTR.view')) {
            $sections[] = ['key' => 'contract', 'items' => Contract::query()->where('employee_id', $employee->id)->whereIn('status', MyContractController::VISIBLE)->with('template')->orderByDesc('start_date')->get()
                ->map(fn (Contract $c) => $item($c->template->name, $c->label(), route('ctr.mine.show', $c)))->all()];
        }

        if ($allows('PER.view')) {
            $sections[] = ['key' => 'performance', 'items' => PerformanceReview::query()->where('employee_id', $employee->id)->whereNotNull('published_revision')->orderByDesc('period')->limit(12)->get()
                ->map(fn (PerformanceReview $r) => $item($r->period, null, route('per.mine.show', $r)))->all()];
        }

        if ($allows('KPI.view')) {
            $sections[] = ['key' => 'kpi', 'items' => KpiAssessment::query()->where('employee_id', $employee->id)->where('status', 'final')->orderByDesc('period')->limit(12)->get()
                ->map(fn (KpiAssessment $a) => $item($a->period, null, route('kpi.mine.show', $a)))->all()];
        }

        if ($allows('DOC.view')) {
            $download = $allows('DOC.download');
            $sections[] = ['key' => 'file', 'items' => Document::query()->where('owner_user_id', $user->getKey())->where('status', 'active')->with('current')->orderByDesc('id')->limit(20)->get()
                ->map(fn (Document $d) => $item($d->title, $d->current?->original_name,
                    $download && $d->current?->isDownloadable() ? route('documents.access', ['version' => $d->current, 'mode' => 'download']) : null))->all()];
        }

        return $sections;
    }
}
