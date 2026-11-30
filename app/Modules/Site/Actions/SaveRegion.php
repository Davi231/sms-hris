<?php

namespace App\Modules\Site\Actions;

use App\Models\User;
use App\Modules\Site\Models\Region;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Master wilayah: buat, ubah nama, aktif/nonaktif. Menentukan jangkauan scope `region`, jadi hanya SITE.manage berscope company. */
class SaveRegion
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{code?: string, name?: string, is_active?: bool} $data */
    public function handle(User $actor, ?Region $region, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?Region
    {
        Gate::forUser($actor)->authorize('SITE.manage', new SimulatedResource); // tanpa atribut: hanya scope company

        $result = null;

        $this->once('site.region.'.$idempotencyKey, function () use ($actor, $region, $data, $expectedVersion, &$result) {
            $row = $region === null ? new Region(['is_active' => true]) : Region::query()->lockForUpdate()->findOrFail($region->id);

            if ($region !== null) {
                RecordVersion::assert($expectedVersion, $row);
            }

            $errors = [];

            if ($region === null) {
                $row->code = strtoupper(trim((string) ($data['code'] ?? '')));

                if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $row->code)) {
                    $errors['code'] = __('site::site.errors.code');
                } elseif (Region::query()->where('code', $row->code)->exists()) {
                    $errors['code'] = __('site::site.errors.region_code_taken');
                }
            }

            $row->name = trim((string) ($data['name'] ?? $row->name));
            $row->is_active = (bool) ($data['is_active'] ?? $row->is_active);

            if ($row->name === '' || mb_strlen($row->name) > 100) {
                $errors['name'] = __('site::site.errors.region_name');
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $row->save();
            $this->audit->record('site.region.saved', actor: $actor, object: $row, critical: true, metadata: ['code' => $row->code, 'active' => $row->is_active]);

            $result = $row->fresh();
        });

        return $result;
    }
}
