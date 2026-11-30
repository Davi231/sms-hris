<?php

namespace App\Modules\Assessment;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Assessment\Listeners\ApplyAssessmentOutcome;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Models\AssessmentTemplate;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;

class AssessmentServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'asm';
    }

    public function register(): void
    {
        $this->callAfterResolving(ApprovalTypes::class, function (ApprovalTypes $types) {
            $types->register('asm.result');
        });
    }

    protected function bootModule(): void
    {
        // Panel penilaian pada halaman kandidat (ATS).
        View::composer('asm::candidate_panel', fn ($view) => $view->with([
            'assessments' => Assessment::query()->where('application_id', $view->getData()['application']->id)->with(['template', 'evaluator'])->orderBy('id')->get(),
            'templates' => AssessmentTemplate::query()->where('status', 'active')->orderBy('code')->get(),
        ]));
        Event::listen(ApprovalSubmitted::class, [ApplyAssessmentOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyAssessmentOutcome::class, 'finalized']);
    }
}
