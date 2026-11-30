<?php

namespace App\Modules\Document\Console;

use App\Modules\Document\Jobs\ScanDocumentVersion;
use App\Modules\Document\Models\DocumentVersion;
use Illuminate\Console\Command;

/** Memindai ulang versi yang masih di karantina (pemindaian gagal atau antrean tertunda). */
class ScanPendingCommand extends Command
{
    protected $signature = 'documents:scan-pending {--minutes=5 : hanya versi yang sudah menunggu selama ini}';

    protected $description = 'Memindai ulang berkas dokumen yang masih di karantina';

    public function handle(): int
    {
        $ids = DocumentVersion::query()->where('status', 'quarantine')->where('created_at', '<=', now()->subMinutes((int) $this->option('minutes')))->pluck('id');

        foreach ($ids as $id) {
            ScanDocumentVersion::dispatch($id);
        }

        $this->info("{$ids->count()} berkas dijadwalkan untuk dipindai.");

        return self::SUCCESS;
    }
}
