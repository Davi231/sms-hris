<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Recruitment\Candidacies;
use App\Modules\Recruitment\Models\Offer;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** Jawaban penawaran: oleh pelamar sendiri, atau dicatat Recruitment beserta catatan. Penawaran lewat batas tidak dapat dijawab (EX-ATS). */
class RespondOffer
{
    use Idempotent;

    public function __construct(private readonly Candidacies $candidacies, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Offer $offer, string $decision, ?string $note, string $idempotencyKey): ?Offer
    {
        $application = $offer->candidacy->application;
        $own = $application->user_id === $actor->getKey();
        $own ? Gate::forUser($actor)->authorize('CAR.apply', new SimulatedResource(['owner_user_id' => $actor->getKey()])) : Gate::forUser($actor)->authorize('ATS.update', $application);

        $result = null;

        $this->once('ats.offer.respond.'.$idempotencyKey, function () use ($actor, $offer, $application, $decision, $note, $own, &$result) {
            $candidacy = $this->candidacies->lock($application);
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            if ($locked->status() !== 'offered' || $locked->expired() || ! in_array($decision, ['accept', 'decline'], true)) {
                Candidacies::fail('offer', 'offer_not_open');
            }

            $note = $own ? (trim((string) $note) ?: null) : Candidacies::text($note, 'note');
            $status = $decision === 'accept' ? 'accepted' : 'declined';
            $locked->update(['status' => $status, 'response_note' => $note, 'responded_at' => now()]);
            $this->candidacies->record($candidacy, $actor, 'offer', $status, $note);
            $this->audit->record('recruitment.offer.'.$status, actor: $actor, object: $locked, critical: true);
            $result = $locked->fresh();
        });

        return $result;
    }
}
