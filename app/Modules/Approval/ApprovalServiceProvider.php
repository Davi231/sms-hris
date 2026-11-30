<?php

namespace App\Modules\Approval;

use App\Modules\Approval\Events\ApprovalDelegationGranted;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalTaskAssigned;
use App\Modules\Approval\Listeners\NotifyApprovers;
use App\Modules\Approval\Listeners\NotifyDelegate;
use App\Modules\Approval\Listeners\NotifyRequester;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class ApprovalServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'apr';
    }

    public function register(): void
    {
        $this->app->singleton(ApprovalTypes::class);
        $this->app->tag([PendingApprovalReminders::class], 'ntf.reminder_sources');
    }

    protected function bootModule(): void
    {
        // Notifikasi berjalan sinkron tetapi aman: Notifier menulis setelah commit dan tidak pernah melempar (BR-09).
        Event::listen(ApprovalTaskAssigned::class, NotifyApprovers::class);
        Event::listen(ApprovalFinalized::class, NotifyRequester::class);
        Event::listen(ApprovalDelegationGranted::class, NotifyDelegate::class);
    }
}
