<?php

namespace App\Modules\Offboarding;

use App\Modules\Asset\Models\Handover;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Config\Parameters;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Offboarding\Models\OffboardingCase;
use App\Modules\Offboarding\Models\OffboardingItem;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Modules\Shift\Models\ShiftEntry;

/**
 * OFF-002: checklist manual (parameter, TODO-DEC-08) dan butir otomatis dari modul sumber. Butir otomatis selesai hanya bila sumbernya
 * selesai; butir yang dikesampingkan (waived) tidak diubah.
 */
class OffboardingChecklist
{
    public function __construct(private readonly Parameters $parameters) {}

    public function sync(OffboardingCase $case): void
    {
        foreach (array_filter(array_map('trim', explode("\n", (string) $this->parameters->get('off.checklist')))) as $label) { // TODO-DEC-08
            $case->items()->firstOrCreate(['kind' => 'manual', 'reference_id' => 0, 'label' => mb_substr($label, 0, 200)]);
        }

        $employee = $case->employee_id;
        $date = $case->effective_date->toDateString();

        foreach (Handover::query()->where('employee_id', $employee)->with('asset')->where(fn ($q) => $q->whereNull('outcome')->orWhereIn('id', $this->references($case, 'asset')))->get() as $h) {
            $this->auto($case, 'asset', $h->id, $h->asset->code.' · '.$h->asset->name, $h->outcome !== null);
        }

        foreach (Ticket::query()->where('employee_id', $employee)->where(fn ($q) => $q->whereIn('status', Ticket::ACTIVE)->orWhereIn('id', $this->references($case, 'ticket')))->get() as $t) {
            $this->auto($case, 'ticket', $t->id, $t->number, ! $t->isActive());
        }

        foreach (ReimbursementClaim::query()->where('employee_id', $employee)->where(fn ($q) => $q->whereIn('status', ['in_review', 'returned', 'approved', 'payment_pending'])->orWhereIn('id', $this->references($case, 'claim')))->get() as $c) {
            $this->auto($case, 'claim', $c->id, $c->number(), in_array($c->getAttribute('status'), ['paid', 'rejected', 'cancelled'], true));
        }

        $this->auto($case, 'schedule', 0, __('off::off.item.schedule'), ! ShiftEntry::query()->where('employee_id', $employee)->where('state', 'published')->where('kind', 'shift')->whereDate('work_date', '>', $date)->exists());
        $this->auto($case, 'assignment', 0, __('off::off.item.assignment'), $case->access_revoked_at !== null && ! Assignment::query()->where('employee_id', $employee)->whereNull('cancelled_at')->whereDate('end_date', '>', $date)->exists());
        $this->auto($case, 'access', 0, __('off::off.item.access'), $case->access_revoked_at !== null);
    }

    /** @return list<int> */
    private function references(OffboardingCase $case, string $kind): array
    {
        return OffboardingItem::query()->where('case_id', $case->id)->where('kind', $kind)->pluck('reference_id')->all();
    }

    private function auto(OffboardingCase $case, string $kind, int $reference, string $label, bool $done): void
    {
        $item = $case->items()->where('kind', $kind)->where('reference_id', $reference)->first() ?? $case->items()->create(['kind' => $kind, 'reference_id' => $reference, 'label' => mb_substr($label, 0, 200)]);

        if ($item->status !== 'waived' && ($item->status === 'done') !== $done) {
            $item->update(['status' => $done ? 'done' : 'pending', 'done_at' => $done ? now() : null]);
        }
    }
}
