<?php

namespace App\Modules\Training\Actions;

use App\Models\User;
use App\Modules\Training\Models\Participant;
use App\Modules\Training\TrainingRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** TRN-003: catat nilai, bukti, dan status peserta. */
class RecordCompletion
{
    use Idempotent;

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly TrainingRules $rules, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  status, score, completed_on, evidence */
    public function handle(User $actor, Participant $participant, array $data, string $idempotencyKey): ?Participant
    {
        Gate::forUser($actor)->authorize('TRN.manage', $this->scope->subject($participant->employee));
        $status = (string) ($data['status'] ?? '');

        if (! in_array($status, ['in_progress', 'completed', 'failed'], true)) {
            TrainingRules::fail('status', 'status');
        }

        $final = $status !== 'in_progress';
        $date = $final ? TrainingRules::date($data['completed_on'] ?? null, 'completed_on') : null;

        if ($final && ($date > BusinessDate::today() || $date < $participant->session->starts_on->toDateString())) {
            TrainingRules::fail('completed_on', 'date');
        }

        $result = null;
        $stored = null;

        try {
            $this->once('trn.result.'.$participant->id.'.'.$idempotencyKey, function () use ($actor, $participant, $data, $status, $date, &$result, &$stored) {
                $row = Participant::query()->lockForUpdate()->findOrFail($participant->id);

                if (in_array($row->status, ['completed', 'failed'], true)) {
                    TrainingRules::fail('status', 'final');
                }

                $stored = ($data['evidence'] ?? null) ? $this->rules->store($data['evidence'], 'evidence') : null;
                $row->update(['status' => $status, 'score' => mb_substr(trim((string) ($data['score'] ?? '')), 0, 20) ?: null, 'completed_on' => $date, 'recorded_by' => $actor->getKey()]
                    + ($stored ? ['evidence_path' => $stored['path'], 'evidence_name' => $stored['name'], 'evidence_mime' => $stored['mime']] : []));
                $this->audit->record('training.result.recorded', actor: $actor, object: $row, metadata: ['status' => $status]);
                $result = $row;
            });
        } catch (Throwable $e) {
            if ($stored) {
                Storage::disk('training')->delete($stored['path']);
            }

            throw $e;
        }

        return $result;
    }
}
