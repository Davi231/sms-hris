<?php

namespace App\Modules\Onboarding;

use App\Modules\Onboarding\Listeners\OpenOnboarding;
use App\Modules\Recruitment\Events\CandidateHired;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class OnboardingServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'onb';
    }

    protected function bootModule(): void
    {
        Event::listen(CandidateHired::class, [OpenOnboarding::class, 'handle']);
    }
}
