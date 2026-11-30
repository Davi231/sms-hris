<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Shift\Models\ShiftCalendarException;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftRules;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/** SHF-005: tanggal pengecualian. Satu yang aktif per site (atau semua site) per tanggal. Tidak mengubah jadwal yang sudah dibuat. TODO-DEC-02 */
class SaveCalendarException
{
    use Idempotent;

    public function __construct(private readonly ShiftAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{site_id?: ?int, date?: string, name?: string} $data */
    public function handle(User $actor, ?ShiftCalendarException $exception, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?ShiftCalendarException
    {
        $siteId = $exception ? $exception->site_id : (((int) ($data['site_id'] ?? 0)) ?: null);
        $this->access->authorizeAny($actor, ShiftAccess::CONFIGURE, $this->access->siteSubject($siteId));

        $result = null;

        $this->once('shf.exception.'.$idempotencyKey, function () use ($actor, $exception, $siteId, $data, $expectedVersion, &$result) {
            $row = $exception ? ShiftCalendarException::query()->lockForUpdate()->findOrFail($exception->id) : null;

            if ($row !== null) {
                RecordVersion::assert($expectedVersion, $row);

                if ($row->status !== 'active') {
                    throw ValidationException::withMessages(['exception' => __('shf::shf.errors.inactive')]);
                }
            }

            $date = ShiftRules::date($data['date'] ?? $row?->date->toDateString(), 'date');
            $name = trim((string) (array_key_exists('name', $data) ? $data['name'] : $row?->name));
            $errors = [];

            if ($name === '' || mb_strlen($name) > 150) {
                $errors['name'] = __('shf::shf.errors.exception_name');
            }

            if ($siteId !== null && ! Site::query()->whereKey($siteId)->exists()) {
                $errors['site_id'] = __('shf::shf.errors.site');
            }

            $taken = ShiftCalendarException::query()->where('status', 'active')->whereDate('date', $date)->where('site_id', $siteId)
                ->when($row !== null, fn ($q) => $q->where('id', '!=', $row->id))->exists();

            if ($taken) {
                $errors['date'] = __('shf::shf.errors.exception_taken');
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $row ??= new ShiftCalendarException(['site_id' => $siteId, 'created_by' => $actor->getKey()]);

            try {
                $row->fill(['date' => $date, 'name' => $name, 'last_edited_by' => $actor->getKey()])->save();
            } catch (UniqueConstraintViolationException) {
                // Simpanan lain masuk sesudah pemeriksaan di atas.
                throw ValidationException::withMessages(['date' => __('shf::shf.errors.exception_taken')]);
            }

            $this->audit->record('shift.exception.saved', actor: $actor, object: $row, metadata: ['site' => $siteId, 'date' => $date, 'name' => $name]);

            $result = $row->fresh();
        });

        return $result;
    }
}
