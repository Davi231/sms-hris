<?php

namespace App\Modules\ClientPortal\Actions;

use App\Models\User;
use App\Modules\ClientPortal\ClientScope;
use App\Modules\ClientPortal\Models\Feedback;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** Tanggapan internal atas evaluasi klien (satu tanggapan, tercatat). */
class RespondFeedback
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, Feedback $feedback, ?string $response, string $idempotencyKey): ?Feedback
    {
        Gate::forUser($actor)->authorize('CPT.review', $feedback);
        $response = trim((string) $response);

        if ($response === '' || mb_strlen($response) > 2000) {
            ClientScope::fail('response', 'response');
        }

        $result = null;

        $this->once('cpt.respond.'.$feedback->id.'.'.$idempotencyKey, function () use ($actor, $feedback, $response, &$result) {
            $row = Feedback::query()->lockForUpdate()->findOrFail($feedback->id);

            if ($row->status !== 'new') {
                ClientScope::fail('response', 'responded');
            }

            $row->update(['status' => 'responded', 'response' => $response, 'responded_by' => $actor->getKey(), 'responded_at' => now()]);
            $this->audit->record('client.feedback.responded', actor: $actor, object: $row);
            $result = $row;
        });

        return $result;
    }
}
