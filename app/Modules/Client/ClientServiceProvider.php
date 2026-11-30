<?php

namespace App\Modules\Client;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Client\Listeners\ApplyClientOutcome;
use App\Modules\Client\Models\Client;
use App\Modules\Document\DocumentOwners;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;

class ClientServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'cli';
    }

    public function register(): void
    {
        $this->app->singleton(ClientIntegrations::class);
        $this->callAfterResolving(ApprovalTypes::class, fn (ApprovalTypes $types) => $types->register('cli.closure'));
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyClientOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyClientOutcome::class, 'finalized']);

        // Dokumen kerja sama: scope dokumen dari scope klien (proyek/wilayah) bila penyedia ada; hanya pemegang DOC.view/download yang melihatnya.
        $this->app->make(DocumentOwners::class)->register('client', function (int $id): ?array {
            return Client::query()->whereKey($id)->exists() ? ['owner_id' => $id] : null;
        });
    }
}
