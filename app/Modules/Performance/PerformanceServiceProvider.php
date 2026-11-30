<?php

namespace App\Modules\Performance;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Config\Parameters;
use App\Modules\Performance\Listeners\ApplyReviewOutcome;
use App\Modules\Performance\Models\PerformanceReview;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;

class PerformanceServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'per';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // Nilai sementara disetujui pemilik proyek 2026-11-29. TODO-DEC-03
            'per.manual_score_max' => ['value' => 100, 'dec' => 'DEC-03', 'note' => 'Nilai manual tertinggi pada penilaian kinerja (terendah 0)', 'min' => 1, 'max' => 1000, 'critical' => true],
        ]));

        $this->callAfterResolving(ApprovalTypes::class, fn (ApprovalTypes $types) => $types->register('per.review'));
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyReviewOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyReviewOutcome::class, 'finalized']);

        // Tautan hasil terbit pada halaman KPI karyawan; halaman itu sudah memastikan kepemilikan.
        View::composer('per::kpi_link', function (ViewContract $view) {
            $review = PerformanceReview::query()->where('kpi_assessment_id', $view->getData()['assessment']->id)->whereNotNull('published_revision')->first();
            $view->with('published', $review !== null && Gate::allows('PER.view', $review) ? $review : null);
        });
    }
}
