<?php

namespace App\Modules\Leave\Actions;

use App\Models\User;
use App\Modules\Leave\LeaveAccess;
use App\Modules\Leave\Models\LeaveType;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** LEV-001: buat atau ubah jenis cuti (scope company). Kode tetap. Perubahan tidak mengubah permintaan yang sudah ada. */
class SaveLeaveType
{
    use Idempotent;

    public function __construct(private readonly LeaveAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{code?: string, name?: string, uses_balance?: bool, requires_attachment?: bool, is_paid?: bool} $data */
    public function handle(User $actor, ?LeaveType $type, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?LeaveType
    {
        Gate::forUser($actor)->authorize($type ? 'LEV.update' : 'LEV.create', $this->access->company());

        $result = null;

        $this->once('lev.type.'.$idempotencyKey, function () use ($actor, $type, $data, $expectedVersion, &$result) {
            $row = $type ? LeaveType::query()->lockForUpdate()->findOrFail($type->id) : null;

            if ($row !== null) {
                RecordVersion::assert($expectedVersion, $row);

                if ($row->status !== 'active') {
                    throw ValidationException::withMessages(['type' => __('lev::lev.errors.inactive')]);
                }
            }

            $given = isset($data['code']) ? mb_strtoupper(trim((string) $data['code'])) : null;
            $code = $row?->code ?? (string) $given;
            $name = trim((string) (array_key_exists('name', $data) ? $data['name'] : $row?->name));
            $errors = [];

            if ($row !== null && $given !== null && $given !== $row->code) {
                $errors['code'] = __('lev::lev.errors.code_fixed');
            } elseif ($row === null && (! preg_match('/^[A-Z0-9_-]{2,30}$/', $code) || LeaveType::query()->where('code', $code)->exists())) {
                $errors['code'] = __('lev::lev.errors.code');
            }

            if ($name === '' || mb_strlen($name) > 100) {
                $errors['name'] = __('lev::lev.errors.name');
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $flags = collect(['uses_balance', 'requires_attachment', 'is_paid'])->mapWithKeys(fn (string $f) => [$f => (bool) ($data[$f] ?? $row?->{$f} ?? false)])->all();
            $row ??= new LeaveType(['code' => $code, 'created_by' => $actor->getKey()]);
            $row->fill($flags + ['name' => $name, 'last_edited_by' => $actor->getKey()])->save();
            $this->audit->record('leave.type.saved', actor: $actor, object: $row, critical: true, metadata: $flags + ['code' => $row->code, 'name' => $name]);

            $result = $row->fresh();
        });

        return $result;
    }
}
