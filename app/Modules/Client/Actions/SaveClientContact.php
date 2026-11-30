<?php

namespace App\Modules\Client\Actions;

use App\Models\User;
use App\Modules\Client\Models\Client;
use App\Modules\Client\Models\ClientContact;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * CLI-002: kontak klien. Nama wajib dan minimal satu dari telepon/email. Tepat satu PIC utama aktif per klien: menjadikan kontak PIC menurunkan PIC
 * lama; PIC utama klien Active tidak bisa dinonaktifkan atau diturunkan tanpa pengganti. Kontak dinonaktifkan, tidak dihapus.
 */
class SaveClientContact
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{name: string, position?: ?string, phone?: ?string, email?: ?string, is_primary?: bool, is_active?: bool} $data */
    public function handle(User $actor, Client $client, ?ClientContact $contact, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?ClientContact
    {
        Gate::forUser($actor)->authorize('CLI.manage', $client);

        $name = trim((string) ($data['name'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? '')) ?: null;
        $email = trim((string) ($data['email'] ?? '')) ?: null;
        $errors = [];

        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = __('cli::cli.errors.contact_name');
        }
        if ($phone === null && $email === null) {
            $errors['phone'] = __('cli::cli.errors.contact_channel');
        }
        if ($phone !== null && ! preg_match('/^[0-9+\-\s()]{6,30}$/', $phone)) {
            $errors['phone'] = __('cli::cli.errors.phone');
        }
        if ($email !== null && (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) {
            $errors['email'] = __('cli::cli.errors.email');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $result = null;

        $this->once('cli.contact.'.$idempotencyKey, function () use ($actor, $client, $contact, $data, $name, $phone, $email, $expectedVersion, &$result) {
            $locked = Client::query()->lockForUpdate()->findOrFail($client->id);

            if ($locked->status === 'inactive') {
                throw ValidationException::withMessages(['client' => __('cli::cli.errors.inactive')]);
            }

            if ($contact !== null && $contact->client_id !== $locked->id) {
                throw ValidationException::withMessages(['contact' => __('cli::cli.errors.contact_other')]);
            }

            $row = $contact ? ClientContact::query()->lockForUpdate()->findOrFail($contact->id) : new ClientContact(['client_id' => $locked->id]);

            if ($contact !== null) {
                RecordVersion::assert($expectedVersion, $row);
            }

            $active = (bool) ($data['is_active'] ?? true);
            $primary = $active && (bool) ($data['is_primary'] ?? false);

            // PIC utama klien Active tidak boleh hilang tanpa pengganti.
            if ($row->exists && $row->is_primary && $row->is_active && ! $primary && $locked->status === 'active') {
                throw ValidationException::withMessages(['is_primary' => __('cli::cli.errors.primary_required')]);
            }

            if ($primary) {
                ClientContact::query()->where('client_id', $locked->id)->where('is_primary', true)->when($row->exists, fn ($q) => $q->where('id', '!=', $row->id))->update(['is_primary' => false]);
            }

            $row->fill(['name' => $name, 'position' => isset($data['position']) && trim($data['position']) !== '' ? mb_substr(trim($data['position']), 0, 100) : null,
                'phone' => $phone, 'email' => $email, 'is_primary' => $primary, 'is_active' => $active])->save();

            $this->audit->record('client.contact.saved', actor: $actor, object: $locked, critical: true, metadata: ['contact' => $row->id, 'primary' => $primary, 'active' => $active]);

            $result = $row->fresh();
        });

        return $result;
    }
}
