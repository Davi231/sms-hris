<?php

namespace App\Modules\Client\Actions;

use App\Models\User;
use App\Modules\Client\Models\Client;
use App\Modules\Client\Models\ClientStatusChange;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** WF-CLI: Draft -> Active (dan Inactive -> Active, dengan alasan). Syarat: nama, dan PIC utama aktif dengan kontak lengkap. */
class ActivateClient
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Client $client, ?string $reason, string $idempotencyKey): ?Client
    {
        Gate::forUser($actor)->authorize('CLI.manage', $client);

        $result = null;

        $this->once('cli.activate.'.$idempotencyKey, function () use ($actor, $client, $reason, &$result) {
            $locked = Client::query()->lockForUpdate()->findOrFail($client->id);

            if (! in_array($locked->status, ['draft', 'inactive'], true)) {
                throw ValidationException::withMessages(['client' => __('cli::cli.errors.not_activatable')]);
            }

            if ($locked->status === 'inactive' && trim((string) $reason) === '') {
                throw ValidationException::withMessages(['reason' => __('cli::cli.errors.reason_required')]);
            }

            $primary = $locked->contacts()->where('is_primary', true)->where('is_active', true)->first();

            if ($primary === null) {
                throw ValidationException::withMessages(['client' => __('cli::cli.errors.pic_required')]);
            }

            $from = $locked->status;
            $locked->update(['status' => 'active', 'activated_at' => now(), 'deactivated_at' => null]);
            ClientStatusChange::create(['client_id' => $locked->id, 'from_status' => $from, 'to_status' => 'active', 'reason' => $reason ? mb_substr(trim($reason), 0, 500) : null, 'actor_id' => $actor->getKey()]);
            $this->audit->record('client.activated', actor: $actor, object: $locked, critical: true, metadata: ['from' => $from]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
