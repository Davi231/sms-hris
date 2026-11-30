<?php

namespace App\Modules\Client\Actions;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Client\ClientIntegrations;
use App\Modules\Client\Models\Client;
use App\Modules\Client\Models\ClientCloseRequest;
use App\Support\Approval\ApprovalEngine;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * EX-CLI: override resmi untuk menutup klien yang masih punya proyek aktif. Lewat approval APR (jenis cli.closure, tahap CLI.review), dengan alasan
 * wajib dan snapshot proyek aktif saat diajukan. Berlaku hanya bila disetujui orang lain; proyek tidak ikut dihapus atau ditutup.
 */
class RequestClosureOverride
{
    use Idempotent;

    public function __construct(private readonly ClientIntegrations $integrations, private readonly ApprovalEngine $engine) {}

    public function handle(User $actor, Client $client, string $reason, string $idempotencyKey): ?ApprovalRequest
    {
        Gate::forUser($actor)->authorize('CLI.manage', $client);

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('cli::cli.errors.reason_required')]);
        }

        $result = null;

        $this->once('cli.override.'.$idempotencyKey, function () use ($actor, $client, $reason, $idempotencyKey, &$result) {
            $locked = Client::query()->lockForUpdate()->findOrFail($client->id);

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['client' => __('cli::cli.errors.not_active_to_close')]);
            }

            $projects = $this->integrations->activeProjects($locked->id);

            if ($projects === []) {
                throw ValidationException::withMessages(['client' => __('cli::cli.errors.override_not_needed')]);
            }

            if (ClientCloseRequest::query()->where('client_id', $locked->id)->where('status', 'in_review')->exists()) {
                throw ValidationException::withMessages(['client' => __('cli::cli.errors.override_pending')]);
            }

            $request = ClientCloseRequest::create(['client_id' => $locked->id, 'status' => 'draft', 'reason' => mb_substr(trim($reason), 0, 500), 'projects_snapshot' => $projects,
                'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);

            $result = $this->engine->submit($request, 'cli.closure', $actor, $locked->code.' · '.$locked->name, 'cli.engine.'.$idempotencyKey);
        });

        return $result;
    }
}
