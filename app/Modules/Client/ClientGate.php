<?php

namespace App\Modules\Client;

use App\Modules\Client\Models\Client;
use Illuminate\Validation\ValidationException;

/** UAT-CLI: klien yang tidak Active tidak boleh menerima proyek baru. PRO memanggil ini sebelum membuat atau memindahkan proyek ke klien. */
class ClientGate
{
    /** @throws ValidationException */
    public function assertCanReceiveProjects(Client|int $client): Client
    {
        $client = $client instanceof Client ? $client->fresh() : Client::query()->find($client);

        if ($client === null || $client->status !== 'active') {
            throw ValidationException::withMessages(['client' => __('cli::cli.errors.not_active')]);
        }

        return $client;
    }
}
