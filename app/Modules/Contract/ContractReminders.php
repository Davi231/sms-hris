<?php

namespace App\Modules\Contract;

use App\Modules\Config\Parameters;
use App\Modules\Contract\Models\Contract;
use App\Modules\Notification\Notifier;
use App\Support\Time\BusinessDate;

/** CTR-005: pengingat sekali sebelum kontrak bertanda tangan berakhir, kepada pembuat dan penyetujunya. */
class ContractReminders
{
    public function __construct(private readonly Parameters $parameters, private readonly Notifier $notifier) {}

    public function run(): int
    {
        $today = BusinessDate::today();
        $until = BusinessDate::now()->addDays((int) $this->parameters->get('ctr.expiry_reminder_days'))->toDateString(); // TODO-DEC-06
        $due = Contract::query()->where('status', 'signed')->whereNull('reminded_at')->whereNotNull('end_date')->whereDate('end_date', '>=', $today)->whereDate('end_date', '<=', $until)->get();

        foreach ($due as $contract) {
            $this->notifier->notify('ctr.contract.expiring', array_filter([$contract->created_by, $contract->approved_by]), [], ['route' => 'ctr.index'], 'ctr.expiring.'.$contract->id);
            $contract->forceFill(['reminded_at' => now()])->save();
        }

        return $due->count();
    }
}
