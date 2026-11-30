<?php

namespace App\Modules\Report\Models;

use Illuminate\Database\Eloquent\Model;

/** Permintaan ekspor. Berkas bersifat sementara dan privat; barisnya tetap disimpan sebagai riwayat. */
class ReportExport extends Model
{
    public const STATUSES = ['queued', 'ready', 'failed', 'expired'];

    protected $table = 'rpt_exports';

    protected $fillable = ['user_id', 'type', 'filters', 'scope_hash', 'status', 'path', 'row_count', 'expires_at'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'expires_at' => 'datetime', 'user_id' => 'integer'];
    }

    public function isDownloadable(): bool
    {
        return $this->status === 'ready' && $this->expires_at !== null && $this->expires_at->isFuture();
    }
}
