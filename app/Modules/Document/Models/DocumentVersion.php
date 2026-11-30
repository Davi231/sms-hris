<?php

namespace App\Modules\Document\Models;

use App\Modules\Document\Exceptions\FinalDocumentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu versi berkas. Setelah final (kontrak), hanya status arsip yang boleh berubah; tidak pernah dihapus. */
class DocumentVersion extends Model
{
    public const DOWNLOADABLE = ['available', 'superseded', 'archived'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_final' => 'boolean', 'scanned_at' => 'datetime', 'finalized_at' => 'datetime', 'size' => 'integer', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $v) {
            if ($v->getOriginal('is_final') && array_diff(array_keys($v->getDirty()), ['status', 'updated_at']) !== []) {
                throw FinalDocumentException::make();
            }
        });

        static::deleting(fn () => throw FinalDocumentException::make()); // versi tidak pernah dihapus
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function isDownloadable(): bool
    {
        return in_array($this->status, self::DOWNLOADABLE, true) && $this->storage_path !== null;
    }
}
