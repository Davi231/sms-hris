<?php

namespace App\Modules\Onboarding\Actions;

use App\Models\User;
use App\Modules\Onboarding\Models\OnboardingCase;
use App\Modules\Onboarding\Models\OnboardingItem;
use App\Modules\Onboarding\Onboarding;
use App\Modules\Shift\ShiftRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** ONB-002: tandai persyaratan manual, atur tenggat; pengecualian resmi (waived) butuh ONB.approve dan alasan (EX-ONB). */
class UpdateOnboardingItem
{
    use Idempotent;

    public function __construct(private readonly Onboarding $onboarding, private readonly AuditLogger $audit) {}

    /** @param array{status?: mixed, note?: mixed, due_date?: mixed} $data */
    public function handle(User $actor, OnboardingItem $item, array $data, string $idempotencyKey): ?OnboardingItem
    {
        $case = $item->case;
        $status = (string) ($data['status'] ?? '');
        $status === 'waived' ? Gate::forUser($actor)->authorize('ONB.approve', new SimulatedResource($case->scopeAttributes())) : Gate::forUser($actor)->authorize('ONB.update', $case);

        $result = null;

        $this->once('onb.item.'.$idempotencyKey, function () use ($actor, $item, $case, $data, $status, &$result) {
            $locked = $this->onboarding->lock($case, OnboardingCase::EDITABLE);
            $row = OnboardingItem::query()->lockForUpdate()->findOrFail($item->id);
            $note = trim((string) ($data['note'] ?? ''));

            if (! in_array($status, ['pending', 'done', 'waived'], true) || ($status === 'done' && $row->kind !== 'manual')) {
                Onboarding::fail('item', 'item_status');
            }

            if ($status === 'waived' && $note === '') {
                Onboarding::fail('note', 'waive_reason');
            }

            $due = ($data['due_date'] ?? '') !== '' && $data['due_date'] !== null ? ShiftRules::date($data['due_date'], 'due_date') : $row->due_date?->toDateString();
            $row->update(['status' => $status, 'note' => $note === '' ? null : mb_substr($note, 0, 500), 'due_date' => $due,
                'done_by' => $status === 'pending' ? null : $actor->getKey(), 'done_at' => $status === 'pending' ? null : now()]);
            $locked->update(['status' => 'checklist']);
            $this->audit->record('onboarding.item.'.$status, actor: $actor, object: $row, critical: $status === 'waived', metadata: ['case' => $locked->id, 'note' => $note ?: null]);
            $result = $row->fresh();
        });

        return $result;
    }
}
