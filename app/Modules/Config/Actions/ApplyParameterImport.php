<?php

namespace App\Modules\Config\Actions;

use App\Models\User;
use App\Modules\Config\ParameterDrafts;
use App\Modules\Config\ParameterImport;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Menerapkan hasil preview sebagai DRAF (tetap lewat validasi dan persetujuan). Semua-atau-tidak-sama-sekali, dan setiap baris
 * diperiksa ULANG di sini: data dari klien tidak dipercaya.
 */
class ApplyParameterImport
{
    use Idempotent;

    public function __construct(private readonly ParameterImport $import, private readonly ParameterDrafts $drafts, private readonly AuditLogger $audit) {}

    /** @param list<array<string, mixed>> $rows @return int|null jumlah draf; null bila kunci idempotensi sudah dipakai */
    public function handle(User $actor, array $rows, string $fileHash, string $idempotencyKey): ?int
    {
        Gate::forUser($actor)->authorize('CFG.configure');

        $count = null;

        $this->once('cfg.import.'.$idempotencyKey, function () use ($actor, $rows, $fileHash, &$count) {
            $seen = [];
            $checked = [];
            foreach (array_values($rows) as $i => $row) {
                $checked[] = $this->import->evaluate(['key' => $row['key'] ?? '', 'value' => $row['value'] ?? null, 'effective_from' => $row['effective_from'] ?? '', 'reason' => $row['reason'] ?? null], $i + 1, $seen);
            }

            if ($checked === [] || array_filter($checked, fn ($r) => $r['errors'] !== []) !== []) {
                throw ValidationException::withMessages(['file' => __('cfg::cfg.errors.import_invalid')]);
            }

            foreach ($checked as $row) {
                $this->drafts->upsertOpen($actor, $row['key'], $row['value'], $row['effective_from'], $row['reason'], replaceOpen: false);
            }

            $this->audit->record('config.import.applied', actor: $actor, critical: true, metadata: ['rows' => count($checked), 'sha256' => $fileHash, 'keys' => array_column($checked, 'key')]);

            $count = count($checked);
        });

        return $count;
    }
}
