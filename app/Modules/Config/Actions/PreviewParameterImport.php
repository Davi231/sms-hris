<?php

namespace App\Modules\Config\Actions;

use App\Models\User;
use App\Modules\Config\ParameterImport;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;

/** Membaca berkas dan menampilkan hasil per baris (nilai sekarang vs baru, galat). Tidak menulis data konfigurasi. */
class PreviewParameterImport
{
    public function __construct(private readonly ParameterImport $import, private readonly AuditLogger $audit) {}

    /** @return array{rows: list<array<string, mixed>>, valid: bool, hash: string} */
    public function handle(User $actor, string $content, string $format): array
    {
        Gate::forUser($actor)->authorize('CFG.configure');

        $seen = [];
        $rows = [];
        foreach ($this->import->parse($content, $format) as $i => $row) {
            $rows[] = $this->import->evaluate($row, $i + 1, $seen);
        }

        $valid = array_filter($rows, fn ($r) => $r['errors'] !== []) === [];
        $hash = hash('sha256', $content);

        $this->audit->record('config.import.previewed', actor: $actor, critical: false, metadata: ['rows' => count($rows), 'valid' => $valid, 'sha256' => $hash]);

        return ['rows' => $rows, 'valid' => $valid, 'hash' => $hash];
    }
}
