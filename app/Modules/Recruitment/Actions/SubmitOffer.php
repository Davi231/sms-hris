<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Recruitment\Candidacies;
use App\Modules\Recruitment\Models\Offer;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** Ajukan penawaran; disetujui orang lain. */
class SubmitOffer
{
    use Idempotent;

    public function __construct(private readonly Candidacies $candidacies, private readonly ApprovalEngine $engine, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Offer $offer, string $idempotencyKey): ?Offer
    {
        Gate::forUser($actor)->authorize('ATS.submit', $offer);

        $result = null;

        $this->once('ats.offer.submit.'.$idempotencyKey, function () use ($actor, $offer, $idempotencyKey, &$result) {
            $this->candidacies->lock($offer->candidacy->application);
            $locked = Offer::query()->lockForUpdate()->findOrFail($offer->id);

            if (! in_array($locked->status(), ['draft', 'returned'], true)) {
                Candidacies::fail('offer', 'offer_open');
            }

            $locked->update(['last_edited_by' => $actor->getKey()]);
            $this->engine->submit($locked, 'ats.offer', $actor, 'OFFER #'.$locked->id.' · '.$locked->candidacy->application->reference, 'ats.offer.engine.'.$idempotencyKey);
            $this->audit->record('recruitment.offer.submitted', actor: $actor, object: $locked, critical: true);
            $result = $locked->fresh();
        });

        return $result;
    }
}
