<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Shift\Models\ShiftPattern;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Validation\ValidationException;

/** SHF-005: pola rotasi N hari (template atau libur). Kode dan site tetap. Mengubah pola tidak mengubah jadwal yang sudah dibuat. */
class SaveShiftPattern
{
    use Idempotent;

    public const MAX_DAYS = 62;

    public function __construct(private readonly ShiftAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{code?: string, name?: string, site_id?: ?int, days?: list<int|string|null>} $data `days` berurutan; kosong/null = libur */
    public function handle(User $actor, ?ShiftPattern $pattern, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?ShiftPattern
    {
        $siteId = $pattern ? $pattern->site_id : (((int) ($data['site_id'] ?? 0)) ?: null);
        $this->access->authorizeAny($actor, ShiftAccess::CONFIGURE, $this->access->siteSubject($siteId));

        $result = null;

        $this->once('shf.pattern.'.$idempotencyKey, function () use ($actor, $pattern, $siteId, $data, $expectedVersion, &$result) {
            $row = $pattern ? ShiftPattern::query()->lockForUpdate()->findOrFail($pattern->id) : null;

            if ($row !== null) {
                RecordVersion::assert($expectedVersion, $row, $row->days()->get());

                if ($row->status !== 'active') {
                    throw ValidationException::withMessages(['pattern' => __('shf::shf.errors.inactive')]);
                }
            }

            $code = $row?->code ?? mb_strtoupper(trim((string) ($data['code'] ?? '')));
            $name = trim((string) (array_key_exists('name', $data) ? $data['name'] : $row?->name));
            $days = array_key_exists('days', $data) ? array_values(array_map(fn ($id) => ((int) $id) ?: null, (array) $data['days'])) : $row?->days()->pluck('template_id')->all() ?? [];
            $errors = [];

            if ($row === null && (! preg_match('/^[A-Z0-9_-]{2,30}$/', $code) || ShiftPattern::query()->where('code', $code)->exists())) {
                $errors['code'] = __('shf::shf.errors.code');
            }

            if ($name === '' || mb_strlen($name) > 100) {
                $errors['name'] = __('shf::shf.errors.name');
            }

            if ($siteId !== null && ! Site::query()->whereKey($siteId)->exists()) {
                $errors['site_id'] = __('shf::shf.errors.site');
            }

            $ids = array_values(array_unique(array_filter($days)));
            $usable = ShiftTemplate::query()->whereIn('id', $ids)->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('site_id')->when($siteId !== null, fn ($w) => $w->orWhere('site_id', $siteId)))->count();

            if ($days === [] || count($days) > self::MAX_DAYS || $usable !== count($ids)) {
                $errors['days'] = __('shf::shf.errors.pattern_days', ['max' => self::MAX_DAYS]);
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $row ??= new ShiftPattern(['code' => $code, 'site_id' => $siteId, 'created_by' => $actor->getKey()]);
            $row->fill(['name' => $name, 'last_edited_by' => $actor->getKey()])->save();
            $row->days()->delete();

            foreach ($days as $index => $template) {
                $row->days()->create(['position' => $index + 1, 'template_id' => $template]);
            }

            $this->audit->record('shift.pattern.saved', actor: $actor, object: $row, metadata: ['code' => $row->code, 'name' => $name, 'days' => $days]);
            $result = $row->fresh();
        });

        return $result;
    }
}
