<?php

namespace App\Support\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Penguncian data (PRD aturan 8): record terkunci menolak update() dan delete()
 * langsung. Kunci disimpan di kolom `locked_at` (nullable).
 *
 * Yang dicek adalah keadaan tersimpan (nilai asli), jadi kunci tidak bisa dibuka
 * dengan mengubah kolomnya lewat update biasa.
 *
 * TODO PAY/CTR: pembukaan ulang terkendali (izin terpisah, alasan, audit).
 * Batas: query builder massal (Model::query()->update()) melewati event model.
 */
trait Lockable
{
    public static function bootLockable(): void
    {
        $guard = function (Model $model): void {
            if ($model->wasLockedInStorage()) {
                throw RecordLockedException::for($model);
            }
        };

        static::updating($guard);
        static::deleting($guard);
    }

    public function isLocked(): bool
    {
        return $this->getAttribute($this->lockColumn()) !== null;
    }

    public function lock(): void
    {
        $this->forceFill([$this->lockColumn() => now()])->save();
    }

    protected function lockColumn(): string
    {
        return 'locked_at';
    }

    protected function wasLockedInStorage(): bool
    {
        return $this->getRawOriginal($this->lockColumn()) !== null;
    }
}
