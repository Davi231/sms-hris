<?php

namespace App\Modules\Shift\Actions;

use App\Models\User;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Modules\Shift\Models\ShiftTemplateVersion;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftRules;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Time\BusinessDate;
use Illuminate\Validation\ValidationException;

/**
 * SHF-001: buat template atau ubah. Kode dan site tetap. Perubahan jam membuat VERSI baru bertanggal efektif (paling cepat hari ini, beralasan);
 * versi lama dan jadwal yang sudah dibuat tidak berubah.
 */
class SaveShiftTemplate
{
    use Idempotent;

    private const TIMES = ['start_time', 'end_time', 'break_start', 'break_minutes'];

    public function __construct(private readonly ShiftAccess $access, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, ?ShiftTemplate $template, array $data, string $idempotencyKey, ?string $expectedVersion = null): ?ShiftTemplate
    {
        $siteId = $template ? $template->site_id : (((int) ($data['site_id'] ?? 0)) ?: null);
        $this->access->authorizeAny($actor, ShiftAccess::CONFIGURE, $this->access->siteSubject($siteId));

        $result = null;

        $this->once('shf.template.'.$idempotencyKey, function () use ($actor, $template, $siteId, $data, $expectedVersion, &$result) {
            $row = $template ? ShiftTemplate::query()->lockForUpdate()->findOrFail($template->id) : null;

            if ($row !== null) {
                RecordVersion::assert($expectedVersion, $row, $row->versions()->get());
                $this->assertEditable($row, $data);
            }

            $code = $row?->code ?? mb_strtoupper(trim((string) ($data['code'] ?? '')));
            $name = trim((string) (array_key_exists('name', $data) ? $data['name'] : $row?->name));
            $errors = [];

            if ($row === null && (! preg_match('/^[A-Z0-9_-]{2,30}$/', $code) || ShiftTemplate::query()->where('code', $code)->exists())) {
                $errors['code'] = __('shf::shf.errors.code');
            }

            if ($name === '' || mb_strlen($name) > 100) {
                $errors['name'] = __('shf::shf.errors.name');
            }

            if ($siteId !== null && ! Site::query()->whereKey($siteId)->exists()) {
                $errors['site_id'] = __('shf::shf.errors.site');
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            // Pembanding = jam yang berlaku pada tanggal efektif yang diminta, bukan versi terbaru (yang bisa saja baru berlaku nanti).
            $latest = $row?->versions()->first();
            $on = is_string($data['effective_from'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['effective_from']) ? $data['effective_from'] : BusinessDate::today();
            $current = $row?->versionOn($on) ?? $latest;
            $times = $this->times($data, $current);
            $changed = $current === null || collect(self::TIMES)->contains(fn (string $key) => $times[$key] !== $current->{$key});
            $effective = $changed ? $this->effective($data, $current) : null;
            $reason = $changed && $current !== null ? ShiftRules::reason($data['reason'] ?? null) : null;

            $row ??= new ShiftTemplate(['code' => $code, 'site_id' => $siteId, 'created_by' => $actor->getKey()]);
            $row->fill(['name' => $name, 'last_edited_by' => $actor->getKey()])->save();

            if ($changed) {
                $row->versions()->create($times + ['version' => ($latest?->version ?? 0) + 1, 'effective_from' => $effective, 'reason' => $reason, 'created_by' => $actor->getKey()]);
            }

            $this->audit->record('shift.template.saved', actor: $actor, object: $row, version: (int) $row->versions()->max('version'),
                metadata: ($changed ? $times + ['effective_from' => $effective, 'reason' => $reason] : []) + ['code' => $row->code, 'name' => $row->name]);

            $result = $row->fresh();
        });

        return $result;
    }

    /** @param array<string, mixed> $data */
    private function assertEditable(ShiftTemplate $row, array $data): void
    {
        if ($row->status !== 'active') {
            throw ValidationException::withMessages(['template' => __('shf::shf.errors.inactive')]);
        }

        if (isset($data['code']) && mb_strtoupper(trim((string) $data['code'])) !== $row->code) {
            throw ValidationException::withMessages(['code' => __('shf::shf.errors.code_fixed')]);
        }
    }

    /** @param array<string, mixed> $data @return array{start_time: string, end_time: string, break_start: ?string, break_minutes: int} */
    private function times(array $data, ?ShiftTemplateVersion $current): array
    {
        $value = fn (string $key) => array_key_exists($key, $data) ? $data[$key] : $current?->{$key};
        $clock = fn (mixed $time) => is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time);
        [$start, $end, $break] = [$value('start_time'), $value('end_time'), $value('break_start') ?: null];
        $minutes = $value('break_minutes') ?? 0;
        $errors = [];

        foreach (['start_time' => $start, 'end_time' => $end] as $key => $time) {
            if (! $clock($time)) {
                $errors[$key] = __('shf::shf.errors.time');
            }
        }

        if ($errors === [] && $start === $end) {
            $errors['end_time'] = __('shf::shf.errors.same_time');
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $length = (ShiftTemplateVersion::minutes($end) - ShiftTemplateVersion::minutes($start) + 1440) % 1440;

        if (filter_var($minutes, FILTER_VALIDATE_INT) === false || (int) $minutes < 0 || (int) $minutes >= $length) {
            throw ValidationException::withMessages(['break_minutes' => __('shf::shf.errors.break_minutes')]);
        }

        if ($break !== null) {
            $offset = $clock($break) ? (ShiftTemplateVersion::minutes($break) - ShiftTemplateVersion::minutes($start) + 1440) % 1440 : null;

            if ($offset === null || (int) $minutes === 0 || $offset + (int) $minutes > $length) {
                throw ValidationException::withMessages(['break_start' => __('shf::shf.errors.break_window')]);
            }
        }

        return ['start_time' => $start, 'end_time' => $end, 'break_start' => $break, 'break_minutes' => (int) $minutes];
    }

    /** @param array<string, mixed> $data */
    private function effective(array $data, ?ShiftTemplateVersion $current): string
    {
        $date = ShiftRules::date($data['effective_from'] ?? BusinessDate::today(), 'effective_from');

        if ($current !== null && $date < BusinessDate::today()) {
            throw ValidationException::withMessages(['effective_from' => __('shf::shf.errors.effective_past')]);
        }

        return $date;
    }
}
