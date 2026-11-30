<?php

namespace App\Modules\Work\Actions;

use App\Models\User;
use App\Modules\Attendance\PrivateFiles;
use App\Modules\Config\Parameters;
use App\Modules\Form\Enums\FieldType;
use App\Modules\Work\Models\WorkReport;
use App\Modules\Work\ReportAccess;
use App\Modules\Work\WorkRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * WRK-002 / UX-03: tiap berkas diproses sendiri-sendiri. Berkas yang salah dilaporkan tanpa membatalkan yang lain; berkas yang sama diunggah
 * ulang dilewati. Gambar disandi ulang (metadata termasuk koordinat dibuang) ke disk privat `work`. Batas ukuran = `wrk.photo_max_kb`.
 */
class AddWorkPhotos
{
    use Idempotent;

    public function __construct(private readonly ReportAccess $access, private readonly PrivateFiles $files, private readonly Parameters $parameters, private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, array<int, UploadedFile>>  $files  kunci field foto => berkas
     * @return array{report: WorkReport, added: int, failed: list<string>}|null null bila kunci sudah dipakai
     */
    public function handle(User $actor, WorkReport $report, array $files, string $idempotencyKey): ?array
    {
        $this->access->authorizeOwn($actor);

        $result = null;
        $stored = [];

        try {
            $this->once('wrk.photos.'.$idempotencyKey, function () use ($actor, $report, $files, &$result, &$stored) {
                $employee = $this->access->lockEmployee($actor);
                $current = WorkReport::query()->where('employee_id', $employee->id)->lockForUpdate()->findOrFail($report->id);

                if (! in_array($current->status(), WorkReport::EDITABLE, true)) {
                    WorkRules::fail('report', 'not_editable');
                }

                $version = WorkRules::draftRevision($current);
                $fields = $current->templateVersion->fields->where('type', FieldType::Photo)->keyBy('key');
                $maxKb = (int) $this->parameters->get('wrk.photo_max_kb'); // TODO-DEC-03
                $added = 0;
                $failed = [];

                foreach ($files as $key => $uploads) {
                    $field = $fields->get($key) ?? WorkRules::fail('photos', 'photo_field');

                    foreach ($uploads as $upload) {
                        $name = $upload->getClientOriginalName();

                        if ($version->photos()->where('field_key', $key)->count() >= $field->max_photos) {
                            $failed[] = __('wrk::wrk.errors.photo_full', ['file' => $name, 'field' => $field->label, 'max' => $field->max_photos]);

                            continue;
                        }

                        try {
                            $file = $this->files->image($upload, 'photos', 'photos', 'work', $maxKb);
                        } catch (ValidationException) {
                            $failed[] = __('wrk::wrk.errors.photo_invalid', ['file' => $name, 'mb' => round($maxKb / 1024, 1)]);

                            continue;
                        }

                        if ($version->photos()->where('field_key', $key)->where('sha256', $file['sha256'])->exists()) {
                            $this->files->delete($file['path'], 'work');

                            continue;
                        }

                        $stored[] = $file['path'];
                        $version->photos()->create(['field_key' => $key, 'path' => $file['path'], 'mime' => $file['mime'], 'sha256' => $file['sha256'], 'uploaded_by' => $actor->getKey()]);
                        $added++;
                    }
                }

                $current->update(['last_edited_by' => $actor->getKey()]);

                if ($added > 0) {
                    $this->audit->record('work.photo.added', actor: $actor, object: $current, version: $current->revision, metadata: ['count' => $added]);
                }

                $result = ['report' => $current->fresh(), 'added' => $added, 'failed' => $failed];
            });
        } catch (Throwable $e) {
            foreach ($stored as $path) {
                $this->files->delete($path, 'work');
            }

            throw $e;
        }

        return $result;
    }
}
