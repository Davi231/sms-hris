<?php

namespace App\Modules\Rbac;

use App\Modules\Auth\Events\ApplicantRegistered;
use App\Modules\Rbac\Console\BootstrapAdminCommand;
use App\Modules\Rbac\Listeners\AssignApplicantRole;
use App\Modules\Rbac\Livewire\AssignmentForm;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

class RbacServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'rbac';
    }

    protected function bootModule(): void
    {
        Event::listen(ApplicantRegistered::class, AssignApplicantRole::class);
        Livewire::component('rbac.assignment-form', AssignmentForm::class);

        if ($this->app->runningInConsole()) {
            $this->commands([BootstrapAdminCommand::class]);
        }
    }
}
