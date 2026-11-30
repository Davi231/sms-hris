<?php

namespace App\Modules\Recruitment;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Recruitment\Listeners\ApplyOfferOutcome;
use App\Modules\Recruitment\Listeners\ApplyVacancyOutcome;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;

class RecruitmentServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'ats';
    }

    public function register(): void
    {
        $this->callAfterResolving(ApprovalTypes::class, function (ApprovalTypes $types) {
            $types->register('ats.vacancy');
            $types->register('ats.offer');
        });
    }

    protected function bootModule(): void
    {
        // Jadwal dan penawaran pada halaman lamaran pelamar; halaman itu sudah memastikan kepemilikan.
        View::composer('ats::applicant_panel', fn ($view) => $view->with('candidacy', app(Candidacies::class)->find($view->getData()['application'])?->load(['interviews', 'offers'])));
        Event::listen(ApprovalSubmitted::class, [ApplyVacancyOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyVacancyOutcome::class, 'finalized']);
        Event::listen(ApprovalSubmitted::class, [ApplyOfferOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyOfferOutcome::class, 'finalized']);
    }
}
