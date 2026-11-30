<?php

namespace App\Modules\Config;

use App\Models\User;
use App\Modules\Config\Models\SystemParameter;
use App\Support\Time\BusinessDate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/** Membuat/mengubah versi terbuka (draft atau validated) sebuah parameter. Satu versi terbuka per kunci. */
class ParameterDrafts
{
    public function __construct(private readonly Parameters $parameters, private readonly ParameterValidator $validator) {}

    /** @return mixed nilai yang sudah di-cast */
    public function cast(string $key, mixed $raw): mixed
    {
        if (! $this->parameters->has($key)) {
            throw ValidationException::withMessages(['key' => __('cfg::cfg.errors.unknown_key')]);
        }

        try {
            return $this->validator->cast($this->parameters->definition($key), $raw);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['value' => $e->getMessage()]);
        }
    }

    public function date(?string $date): string
    {
        try {
            return Carbon::parse($date ?? BusinessDate::today())->toDateString();
        } catch (Throwable) {
            throw ValidationException::withMessages(['effective_from' => __('cfg::cfg.errors.date_invalid')]);
        }
    }

    /** Dipanggil di dalam transaksi. $replaceOpen=false: versi terbuka yang ada ditolak, bukan ditimpa. */
    public function upsertOpen(User $actor, string $key, mixed $rawValue, ?string $from, ?string $reason, bool $replaceOpen, ?int $sourceVersion = null): SystemParameter
    {
        $value = $this->cast($key, $rawValue);
        $from = $this->date($from);

        $rows = SystemParameter::query()->where('key', $key)->lockForUpdate()->get();
        $open = $rows->first(fn ($r) => in_array($r->status, ['draft', 'validated'], true));

        if ($open && ! $replaceOpen) {
            throw ValidationException::withMessages(['key' => __('cfg::cfg.errors.open_exists', ['key' => $key])]);
        }

        $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null;

        if ($open) {
            $open->update([
                'value' => $value, 'effective_from' => $from, 'change_reason' => $reason, 'status' => 'draft', 'last_edited_by' => $actor->id,
                'validated_by' => null, 'validated_at' => null, 'source_version' => $sourceVersion ?? $open->source_version,
            ]);

            return $open->fresh();
        }

        try {
            return SystemParameter::create([
                'key' => $key, 'value' => $value, 'effective_from' => $from, 'version' => (int) $rows->max('version') + 1, 'status' => 'draft',
                'created_by' => $actor->id, 'last_edited_by' => $actor->id, 'change_reason' => $reason, 'source_version' => $sourceVersion,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Draf orang lain tersimpan di antara pembacaan dan penyimpanan; nomor versi unik mencegah dua draf.
            throw ValidationException::withMessages(['key' => __('cfg::cfg.errors.open_exists', ['key' => $key])]);
        }
    }
}
