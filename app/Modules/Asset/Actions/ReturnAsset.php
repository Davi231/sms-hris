<?php

namespace App\Modules\Asset\Actions;

use App\Models\User;
use App\Modules\Asset\AssetRules;
use App\Modules\Asset\Models\Asset;
use App\Modules\Asset\Models\Handover;
use App\Modules\Document\Scanning\MalwareScanner;
use App\Modules\Document\UploadValidator;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** AST-003: catat pengembalian atau kehilangan. Rusak atau hilang wajib berita acara; tidak ada potongan gaji otomatis. */
class ReturnAsset
{
    use Idempotent;

    public function __construct(private readonly UploadValidator $validator, private readonly MalwareScanner $scanner, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  outcome (returned|damaged|lost), returned_on, incident_report, incident */
    public function handle(User $actor, Handover $handover, array $data, string $idempotencyKey): ?Handover
    {
        Gate::forUser($actor)->authorize('AST.manage', $handover->asset);
        $outcome = (string) ($data['outcome'] ?? '');
        $date = (string) ($data['returned_on'] ?? '') ?: BusinessDate::today();
        $report = trim((string) ($data['incident_report'] ?? ''));

        if (! in_array($outcome, ['returned', 'damaged', 'lost'], true)) {
            AssetRules::fail('outcome', 'outcome');
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > BusinessDate::today() || $date < $handover->assigned_on->toDateString()) {
            AssetRules::fail('returned_on', 'date');
        }

        if ($outcome !== 'returned' && ($report === '' || mb_strlen($report) > 3000)) {
            AssetRules::fail('incident_report', 'incident');
        }

        $result = null;
        $stored = [];

        try {
            $this->once('ast.return.'.$handover->id.'.'.$idempotencyKey, function () use ($actor, $handover, $data, $outcome, $date, $report, &$result, &$stored) {
                $asset = Asset::query()->lockForUpdate()->findOrFail($handover->asset_id);
                $row = Handover::query()->lockForUpdate()->findOrFail($handover->id);

                if ($row->outcome !== null) {
                    AssetRules::fail('outcome', 'already_returned');
                }

                $stored = $outcome === 'returned' ? [] : $this->file($data['incident'] ?? null);
                $row->update($stored + ['outcome' => $outcome, 'returned_on' => $date, 'incident_report' => $report === '' ? null : $report, 'received_by' => $actor->getKey(), 'open_key' => null]);
                $asset->update(match ($outcome) {
                    'returned' => ['status' => 'available', 'condition' => 'good'],
                    'damaged' => ['status' => 'repair', 'condition' => 'damaged'],
                    'lost' => ['status' => 'lost'],
                });
                $this->audit->record('asset.returned', actor: $actor, object: $asset, critical: $outcome !== 'returned', metadata: ['handover' => $row->id, 'outcome' => $outcome]);
                $result = $row;
            });
        } catch (Throwable $e) {
            if (isset($stored['incident_path'])) {
                Storage::disk('asset')->delete($stored['incident_path']);
            }

            throw $e;
        }

        return $result;
    }

    /** @return array<string, string> */
    private function file(?UploadedFile $file): array
    {
        if ($file === null) {
            return [];
        }

        try {
            $checked = $this->validator->validate($file, 'other');
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['incident' => collect($e->errors())->flatten()->all()]);
        }

        if (! $this->scanner->scan($file->getRealPath(), $checked['extension'])->isClean()) {
            AssetRules::fail('incident', 'unsafe');
        }

        $path = 'incidents/'.now()->format('Y/m').'/'.Str::ulid().'.'.$checked['extension'];
        Storage::disk('asset')->put($path, (string) file_get_contents($file->getRealPath()));

        return ['incident_path' => $path, 'incident_name' => $checked['name'], 'incident_mime' => $checked['mime']];
    }
}
