<?php

namespace App\Modules\Client\Actions;

use App\Models\User;
use App\Modules\Client\ClientIntegrations;
use App\Modules\Client\ClientScope;
use App\Modules\Client\Models\Client;
use App\Modules\Client\Models\ClientStatusChange;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * WF-CLI: Active -> Inactive dengan alasan. Ditolak bila klien masih punya proyek aktif (EX-CLI): selesaikan proyeknya, atau ajukan override resmi
 * (RequestClosureOverride). Tidak ada data yang dihapus; histori proyek tetap tampil.
 */
class DeactivateClient
{
    use Idempotent;

    public function __construct(private readonly ClientIntegrations $integrations, private readonly ClientScope $scope, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Client $client, string $reason, string $idempotencyKey): ?Client
    {
        Gate::forUser($actor)->authorize('CLI.manage', $client);

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('cli::cli.errors.reason_required')]);
        }

        $result = null;

        $this->once('cli.deactivate.'.$idempotencyKey, function () use ($actor, $client, $reason, &$result) {
            $locked = Client::query()->lockForUpdate()->findOrFail($client->id);

            if ($locked->status !== 'active') {
                throw ValidationException::withMessages(['client' => __('cli::cli.errors.not_active_to_close')]);
            }

            if ($projects = $this->integrations->activeProjects($locked->id)) {
                // Proyek di luar jangkauan pelaku menghalangi juga, tetapi tidak disebut nama atau jumlahnya.
                if (count($this->integrations->activeProjects($locked->id, $this->scope->reach($actor, 'CLI.manage'))) < count($projects)) {
                    throw ValidationException::withMessages(['client' => __('cli::cli.errors.has_hidden_projects')]);
                }

                throw ValidationException::withMessages(['client' => __('cli::cli.errors.has_projects', ['count' => count($projects), 'names' => implode(', ', array_slice(array_column($projects, 'name'), 0, 5))])]);
            }

            $locked->update(['status' => 'inactive', 'deactivated_at' => now()]);
            ClientStatusChange::create(['client_id' => $locked->id, 'from_status' => 'active', 'to_status' => 'inactive', 'reason' => mb_substr(trim($reason), 0, 500), 'actor_id' => $actor->getKey()]);
            $this->audit->record('client.deactivated', actor: $actor, object: $locked, critical: true, metadata: ['via' => 'direct']);

            $result = $locked->fresh();
        });

        return $result;
    }
}
