<?php

namespace App\Modules\Document\Actions;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Document\DocumentOwners;
use App\Modules\Document\Jobs\ScanDocumentVersion;
use App\Modules\Document\Models\Document;
use App\Modules\Document\Models\DocumentVersion;
use App\Modules\Document\UploadValidator;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * DOC-002: dokumen baru (versi 1) di KARANTINA. Izin DOC.create diperiksa terhadap scope pemilik yang diminta,
 * berkas divalidasi (ukuran, ekstensi, MIME isi), disimpan privat dengan nama acak, lalu dipindai; baru Available setelah bersih.
 */
class UploadDocument
{
    use Idempotent;

    public function __construct(
        private readonly UploadValidator $validator, private readonly DocumentOwners $owners, private readonly Parameters $parameters, private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{category: string, title?: ?string, owner_type?: string, owner_id?: ?int, owner_user_id?: ?int, unit_id?: ?int, region_id?: ?int, project_id?: ?int, site_id?: ?int}  $meta
     */
    public function handle(User $actor, UploadedFile $file, array $meta, string $idempotencyKey): ?DocumentVersion
    {
        $ownerType = $meta['owner_type'] ?? 'user';

        if (! $this->owners->has($ownerType)) {
            throw ValidationException::withMessages(['owner_type' => __('doc::doc.errors.owner_type')]);
        }

        $attributes = array_filter([
            'unit' => $meta['unit_id'] ?? null, 'region' => $meta['region_id'] ?? null, 'project' => $meta['project_id'] ?? null, 'site' => $meta['site_id'] ?? null,
            'owner_user_id' => $meta['owner_user_id'] ?? null,
        ], fn ($v) => $v !== null);

        Gate::forUser($actor)->authorize('DOC.create', new SimulatedResource($attributes, $actor->getKey(), 'draft'));

        $info = $this->validator->validate($file, (string) ($meta['category'] ?? ''));
        $result = null;

        $this->once('doc.upload.'.$idempotencyKey, function () use ($actor, $file, $meta, $ownerType, $info, &$result) {
            $path = $this->path();
            Storage::disk('documents')->put($path, fopen($file->getRealPath(), 'rb'));

            try {
                $months = $this->parameters->get('doc.retention_months'); // TODO-DEC-08: retensi belum diputuskan (null = tanpa batas)

                $document = Document::create([
                    'public_id' => (string) Str::ulid(), 'category' => $meta['category'], 'title' => mb_substr(trim((string) ($meta['title'] ?? '')) ?: $info['name'], 0, 160),
                    'owner_type' => $ownerType, 'owner_id' => $meta['owner_id'] ?? null, 'owner_user_id' => $meta['owner_user_id'] ?? null,
                    'unit_id' => $meta['unit_id'] ?? null, 'region_id' => $meta['region_id'] ?? null, 'project_id' => $meta['project_id'] ?? null, 'site_id' => $meta['site_id'] ?? null,
                    'retention_until' => $months ? BusinessDate::now()->addMonths((int) $months)->toDateString() : null, 'created_by' => $actor->getKey(),
                ]);

                $version = $this->createVersion($document, 1, $info, $path, $actor);
                $this->audit->record('document.uploaded', actor: $actor, object: $document, critical: true, version: 1,
                    metadata: ['category' => $document->category, 'version' => $version->public_id, 'sha256' => $info['sha256'], 'size' => $info['size']]);
            } catch (Throwable $e) {
                Storage::disk('documents')->delete($path);

                throw $e;
            }

            DB::afterCommit(fn () => ScanDocumentVersion::dispatch($version->id));
            $result = $version;
        });

        return $result;
    }

    public function path(): string
    {
        return now()->format('Y/m').'/'.Str::ulid();
    }

    /** @param array{name: string, extension: string, mime: string, size: int, sha256: string} $info */
    public function createVersion(Document $document, int $number, array $info, string $path, User $actor): DocumentVersion
    {
        return DocumentVersion::create([
            'public_id' => (string) Str::ulid(), 'document_id' => $document->id, 'version' => $number, 'status' => 'quarantine', 'original_name' => $info['name'],
            'extension' => $info['extension'], 'mime' => $info['mime'], 'size' => $info['size'], 'sha256' => $info['sha256'], 'storage_path' => $path, 'uploaded_by' => $actor->getKey(),
        ]);
    }
}
