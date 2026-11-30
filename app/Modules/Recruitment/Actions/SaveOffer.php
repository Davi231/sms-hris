<?php

namespace App\Modules\Recruitment\Actions;

use App\Models\User;
use App\Modules\Career\ApplicationProgress;
use App\Modules\Career\Models\Application;
use App\Modules\Recruitment\Candidacies;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;

/** ATS-004: draf penawaran; satu penawaran berjalan per kandidat. */
class SaveOffer
{
    use Idempotent;

    public function __construct(private readonly Candidacies $candidacies, private readonly ApplicationProgress $progress, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Application $application, array $data, string $idempotencyKey): mixed
    {
        Gate::forUser($actor)->authorize('ATS.create', $application);

        $result = null;

        $this->once('ats.offer.'.$idempotencyKey, function () use (&$result, $actor, $application, $data) {
            $candidacy = $this->candidacies->lock($application);
            $current = $candidacy->offers()->whereIn('status', Offer::OPEN)->first();

            if ($current !== null && ! in_array($current->status(), ['draft', 'returned'], true) && ! $current->expired()) {
                Candidacies::fail('offer', 'offer_open');
            }

            $start = ShiftRules::date($data['start_date'] ?? null, 'start_date');
            $expires = ShiftRules::date($data['expires_on'] ?? null, 'expires_on');

            if ($expires < BusinessDate::today() || $start < BusinessDate::today()) {
                Candidacies::fail('expires_on', 'offer_dates');
            }

            $values = ['position_title' => Candidacies::text($data['position_title'] ?? null, 'position_title', 150), 'start_date' => $start, 'expires_on' => $expires,
                'note' => trim((string) ($data['note'] ?? '')) ?: null, 'last_edited_by' => $actor->getKey()];

            if ($current !== null && $current->expired()) {
                $current->update(['status' => 'withdrawn']);
                $current = null;
            }

            $offer = $current ?? $candidacy->offers()->make(['status' => 'draft', 'created_by' => $actor->getKey()]);
            $offer->fill($values)->save();
            $this->candidacies->record($candidacy, $actor, 'offer', $offer->position_title);
            $this->audit->record('recruitment.offer.saved', actor: $actor, object: $offer);

            $result = $offer->fresh();
        });

        return $result;
    }
}
