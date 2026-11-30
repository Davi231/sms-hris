<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Pencatat audit (irisan minimal modul AUD).
 *
 * - critical: true  -> bila gagal, lempar AuditFailedException sehingga DB::transaction
 *   pemanggil batal (aturan 11). Panggil di DALAM transaksi aksi.
 * - critical: false -> kegagalan dilaporkan ke log aplikasi dan tidak mengganggu alur
 *   (mis. security log percobaan login).
 *
 * TODO AUD: retensi, pengarsipan, UI, ekspor berizin, backup/restore.
 */
class AuditLogger
{
    public function record(
        string $action,
        mixed $actor = null,
        mixed $object = null,
        string $result = 'success',
        bool $critical = false,
        ?array $scope = null,
        ?int $version = null,
        array $metadata = [],
    ): ?AuditLog {
        try {
            $actorId = match (true) {
                $actor instanceof Model => $actor->getKey(),
                is_int($actor) => $actor,
                default => Auth::id(),
            };

            return AuditLog::create([
                'occurred_at' => now(),
                'actor_id' => $actorId,
                'action' => $action,
                'module' => AuditEvents::domain($action),
                'object_type' => $object instanceof Model ? $object::class : (is_array($object) ? ($object[0] ?? null) : null),
                'object_id' => $object instanceof Model ? (string) $object->getKey() : (is_array($object) ? (string) ($object[1] ?? '') : null),
                'object_version' => $version,
                'result' => $result,
                'critical' => $critical,
                'scope' => $scope,
                'ip' => app()->runningInConsole() ? null : request()->ip(),
                'metadata' => $metadata === [] ? null : Redactor::redact($metadata),
                'correlation_id' => app(CorrelationId::class)->get(),
            ]);
        } catch (Throwable $e) {
            if ($critical) {
                throw new AuditFailedException('Audit aksi kritis gagal ditulis: '.$action, 0, $e);
            }

            report($e);

            return null;
        }
    }
}
