<?php

namespace App\Modules\Training;

use App\Modules\Config\Parameters;
use App\Modules\Notification\Notifier;
use App\Modules\Training\Models\Certificate;
use App\Support\Time\BusinessDate;

/** EX-TRN: sertifikat terbaru yang akan atau sudah berakhir memberi tahu pemegang dan penerbitnya, sekali per sertifikat dan keadaan. */
class TrainingReminders
{
    public function __construct(private readonly Parameters $parameters, private readonly Notifier $notifier) {}

    public function run(): int
    {
        $days = (int) $this->parameters->get('trn.expiry_reminder_days'); // TODO-DEC-09
        $due = Certificate::query()->current()->whereNotNull('expires_on')->whereDate('expires_on', '<=', BusinessDate::now()->addDays($days)->toDateString())->with(['employee', 'course'])->get();

        foreach ($due as $certificate) {
            $state = $certificate->validity($days);
            $this->notifier->notify('trn.certificate.expiring', array_filter([$certificate->employee->user_id, $certificate->issued_by]), ['request' => $certificate->course->code.' · '.$certificate->employee->employee_number],
                null, 'trn.'.$state.'.'.$certificate->id);
        }

        return $due->count();
    }
}
