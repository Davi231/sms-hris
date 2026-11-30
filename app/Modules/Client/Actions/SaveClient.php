<?php

namespace App\Modules\Client\Actions;

use App\Models\User;
use App\Modules\Client\Models\Client;
use App\Modules\Client\Models\ClientStatusChange;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * CLI-001: klien baru (draf) atau perubahan nama/alamat. Kode 2-30 karakter (huruf besar, angka, strip, garis bawah), unik tanpa membedakan
 * huruf besar kecil, dan TIDAK berubah setelah dibuat. Klien nonaktif tidak diubah (aktifkan ulang dulu).
 */
class SaveClient
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{code?: string, name: string, address?: ?string} $data */
    public function handle(User $actor, ?Client $client, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?Client
    {
        // Klien baru belum punya proyek, jadi hanya scope company yang mencakupnya: pemegang scope proyek tidak boleh membuat klien di luar mandatnya.
        Gate::forUser($actor)->authorize('CLI.manage', $client ?? new SimulatedResource([], $actor->getKey(), 'draft'));

        $name = trim((string) ($data['name'] ?? ''));
        $address = isset($data['address']) && trim($data['address']) !== '' ? mb_substr(trim($data['address']), 0, 1000) : null;

        if ($name === '' || mb_strlen($name) > 150) {
            throw ValidationException::withMessages(['name' => __('cli::cli.errors.name')]);
        }

        $result = null;

        $this->once('cli.save.'.$idempotencyKey, function () use ($actor, $client, $data, $name, $address, $expectedVersion, &$result) {
            if ($client === null) {
                $code = strtoupper(trim((string) ($data['code'] ?? '')));

                if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $code)) {
                    throw ValidationException::withMessages(['code' => __('cli::cli.errors.code')]);
                }

                if (Client::query()->where('code', $code)->exists()) {
                    throw ValidationException::withMessages(['code' => __('cli::cli.errors.code_taken')]);
                }

                $row = Client::create(['code' => $code, 'name' => $name, 'address' => $address, 'status' => 'draft', 'created_by' => $actor->getKey()]);
                ClientStatusChange::create(['client_id' => $row->id, 'from_status' => null, 'to_status' => 'draft', 'actor_id' => $actor->getKey()]);
                $this->audit->record('client.created', actor: $actor, object: $row, critical: true, metadata: ['code' => $code, 'name' => $name]);
            } else {
                $row = Client::query()->lockForUpdate()->findOrFail($client->id);
                RecordVersion::assert($expectedVersion, $row);

                if ($row->status === 'inactive') {
                    throw ValidationException::withMessages(['client' => __('cli::cli.errors.inactive')]);
                }

                $before = $row->only(['name', 'address']);
                $row->update(['name' => $name, 'address' => $address]);
                $this->audit->record('client.updated', actor: $actor, object: $row, critical: true, metadata: ['before' => $before, 'after' => ['name' => $name, 'address' => $address]]);
            }

            $result = $row->fresh();
        });

        return $result;
    }
}
