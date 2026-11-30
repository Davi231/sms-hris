<?php

namespace App\Modules\Career;

use App\Modules\Career\Models\Application;

/** Pintu tulis untuk ATS: hanya status publik. Lamaran yang ditarik pelamar tidak diubah. */
class ApplicationProgress
{
    public function set(Application $application, string $status): void
    {
        $fresh = Application::query()->findOrFail($application->id);

        if ($fresh->getAttribute('status') !== 'withdrawn') {
            $fresh->update(['status' => $status]);
        }
    }
}
