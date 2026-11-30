<?php

namespace App\Modules\Manpower;

use App\Modules\Manpower\Models\ManpowerRequest;
use Illuminate\Validation\ValidationException;

/** MAN-002: lowongan hanya untuk permintaan yang disetujui, belum ditutup, dan masih punya kursi kosong. ATS memanggil ini. */
class ManpowerGate
{
    public function __construct(private readonly FillReader $fills) {}

    /** @throws ValidationException */
    public function assertCanOpenVacancy(ManpowerRequest|int $request): ManpowerRequest
    {
        $request = $request instanceof ManpowerRequest ? $request->fresh() : ManpowerRequest::query()->find($request);
        $progress = $request === null || $request->getAttribute('status') !== 'approved' ? null : $this->fills->progress($request);

        if ($progress === null || $progress['filled'] >= $progress['required']) {
            throw ValidationException::withMessages(['request' => __('man::man.errors.no_vacancy')]);
        }

        return $request;
    }
}
