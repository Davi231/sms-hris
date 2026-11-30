<?php

namespace App\Modules\Contract\Listeners;

use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalDecision;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Config\Parameters;
use App\Modules\Contract\ContractAccess;
use App\Modules\Contract\MergeData;
use App\Modules\Contract\Models\Contract;
use App\Modules\Contract\Models\TemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\DB;

/** Persetujuan template dan kontrak. Kontrak disetujui: nomor unik diberikan, isi dibekukan (CTR-003). */
class ApplyContractOutcome
{
    public function __construct(private readonly Parameters $parameters, private readonly AuditLogger $audit) {}

    public function submitted(ApprovalSubmitted $event): void
    {
        $this->subject($event->request)?->update(['status' => 'in_review']);
    }

    public function finalized(ApprovalFinalized $event): void
    {
        $subject = $this->subject($event->request);

        if ($subject === null) {
            return;
        }

        $decider = $event->request->finalized_by;
        $status = ['approved' => 'approved', 'rejected' => 'rejected'][$event->outcome] ?? 'returned';
        $note = ApprovalDecision::query()->where('request_id', $event->request->id)->latest('id')->value('reason');

        if ($subject instanceof TemplateVersion) {
            $subject->update(['status' => $status] + ($status === 'approved' ? ['approved_by' => $decider, 'approved_at' => now()] : []));

            if ($status === 'approved') {
                $subject->template->update(['status' => 'active']);
            }
        } elseif ($status === 'approved') {
            if (MergeData::missing($subject->templateVersion->body, $subject->data) !== []) {
                ContractAccess::fail('contract', 'missing');
            }

            $number = $this->nextNumber($subject);
            $data = ['contract.number' => $number] + $subject->data;
            $subject->update(['status' => 'approved', 'number' => $number, 'data' => $data, 'body' => MergeData::render($subject->templateVersion->body, $data), 'approved_by' => $decider, 'locked_at' => now()]);
        } else {
            $subject->update(['status' => $status === 'rejected' ? 'cancelled' : 'returned', 'reason' => $note === null ? null : mb_substr($note, 0, 500)]);
        }

        $this->audit->record('contract.'.($subject instanceof TemplateVersion ? 'template' : 'document').'.'.$status, actor: $decider, object: $subject, critical: true);
    }

    /** Nomor urut per tahun; baris urutan dikunci. Format sementara (TODO-DEC-06). */
    private function nextNumber(Contract $contract): string
    {
        $year = (int) substr(BusinessDate::today(), 0, 4);
        DB::table('ctr_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
        $last = (int) DB::table('ctr_sequences')->where('year', $year)->lockForUpdate()->value('last_number') + 1;
        DB::table('ctr_sequences')->where('year', $year)->update(['last_number' => $last]);

        return strtr((string) $this->parameters->get('ctr.number_format'), [
            '{seq}' => str_pad((string) $last, 4, '0', STR_PAD_LEFT), '{type}' => strtoupper($contract->template->type), '{month}' => substr(BusinessDate::today(), 5, 2), '{year}' => (string) $year,
        ]);
    }

    private function subject(ApprovalRequest $approval): Contract|TemplateVersion|null
    {
        return in_array($approval->subject_type, [Contract::class, TemplateVersion::class], true) ? $approval->subject_type::query()->lockForUpdate()->find($approval->subject_id) : null;
    }
}
