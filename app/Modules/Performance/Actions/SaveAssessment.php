<?php

namespace App\Modules\Performance\Actions;

use App\Models\User;
use App\Modules\Attendance\PrivateFiles;
use App\Modules\Config\Parameters;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\Models\PrivateNote;
use App\Modules\Performance\PerRules;
use App\Modules\Performance\ReviewAccess;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * PER-001/002: reviewer mengisi nilai manual beserta alasan dan bukti, feedback, rencana perbaikan, dan catatan privatnya. Simpan = draf;
 * kirim = Reviewed, menunggu persetujuan. Isi tidak masuk audit.
 */
class SaveAssessment
{
    use Idempotent;

    public function __construct(private readonly ReviewAccess $access, private readonly Parameters $parameters, private readonly PrivateFiles $files, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit) {}

    /** @param array{manual_score?: mixed, manual_reason?: mixed, feedback?: mixed, improvement_plan?: mixed, private_note?: mixed, evidence?: ?UploadedFile} $data */
    public function handle(User $actor, PerformanceReview $review, array $data, bool $send, string $idempotencyKey, ?string $expectedVersion = null): ?PerformanceReview
    {
        Gate::forUser($actor)->authorize('PER.review', $review);

        $result = null;
        $stored = null;

        try {
            $this->once('per.assess.'.$idempotencyKey, function () use ($actor, $review, $data, $send, $idempotencyKey, $expectedVersion, &$result, &$stored) {
                $locked = $this->access->lock($actor, $review, PerformanceReview::ASSESSABLE);
                $this->access->assertVersion($expectedVersion, $locked);
                $version = $locked->current();
                $max = (float) $this->parameters->get('per.manual_score_max', $locked->period_start);

                $values = [
                    'manual_score' => PerRules::score($data['manual_score'] ?? null, $max),
                    'manual_reason' => PerRules::text($data['manual_reason'] ?? null, 'manual_reason', 1000),
                    'feedback' => PerRules::text($data['feedback'] ?? null, 'feedback', 3000),
                    'improvement_plan' => PerRules::text($data['improvement_plan'] ?? null, 'improvement_plan', 3000),
                ];
                $note = PerRules::text($data['private_note'] ?? null, 'private_note', 3000);

                if ($send) {
                    if ($this->access->kpiStale($locked, $version)) {
                        PerRules::fail('review', 'kpi_changed');
                    }

                    if ($values['manual_score'] === null) {
                        PerRules::fail('manual_score', 'required');
                    }

                    if ($values['manual_reason'] === null) {
                        PerRules::fail('manual_reason', 'required');
                    }
                }

                if (($data['evidence'] ?? null) !== null) {
                    $stored = $this->files->evidence($data['evidence'], 'evidence', 'evidence', 'performance');
                    $values += ['evidence_path' => $stored['path'], 'evidence_mime' => $stored['mime'], 'evidence_sha256' => $stored['sha256'], 'evidence_by' => $actor->getKey()];
                }

                $version->update($values + ['reviewed_by' => $actor->getKey(), 'reviewed_at' => $send ? now() : $version->reviewed_at, 'contributors' => $version->withContributor($actor->getKey())]);
                $mine = PrivateNote::query()->where('version_id', $version->id)->where('author_id', $actor->getKey())->first();

                if ($mine !== null) {
                    $mine->update(['note' => $note]);
                } elseif ($note !== null) {
                    PrivateNote::create(['version_id' => $version->id, 'author_id' => $actor->getKey(), 'note' => $note]);
                }

                $locked->update(['last_edited_by' => $actor->getKey()]);
                $this->audit->record('performance.review.saved', actor: $actor, object: $locked, version: $locked->revision, metadata: ['evidence' => $stored !== null]);

                if ($send) {
                    $label = $locked->number().' · '.$locked->employee->employee_number.' · '.$locked->period; // tanpa nilai
                    $this->engine->submit($locked, 'per.review', $actor, $label, 'per.engine.'.$idempotencyKey);
                    $this->audit->record('performance.review.reviewed', actor: $actor, object: $locked, critical: true, version: $locked->revision);
                }

                $result = $locked->fresh();
            });
        } catch (Throwable $e) {
            $this->files->delete($stored['path'] ?? null, 'performance'); // berkas tidak tersisa bila transaksi batal

            throw $e;
        }

        return $result;
    }
}
