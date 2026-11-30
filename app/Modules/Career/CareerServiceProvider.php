<?php

namespace App\Modules\Career;

use App\Modules\Config\Parameters;
use App\Support\Module\ModuleServiceProvider;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Support\Facades\View;

class CareerServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'car';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // Nilai sementara disetujui pemilik proyek 2026-11-29. TODO-DEC-05
            'car.consent_version' => ['value' => 1, 'dec' => 'DEC-05', 'note' => 'Versi teks persetujuan privasi pelamar; naikkan bila teksnya berubah agar diminta ulang', 'min' => 1, 'max' => 999, 'critical' => true],
            'car.cv_max_kb' => ['value' => 5120, 'dec' => 'DEC-05', 'note' => 'Ukuran terbesar berkas CV (KB)', 'min' => 100, 'max' => 20480],
        ]));
    }

    protected function bootModule(): void
    {
        // Daftar lamaran pada halaman lowongan (Management); halaman itu sudah memeriksa CAR.view atas lowongannya.
        View::composer('car::vacancy_applications', fn (ViewContract $view) => $view->with('applications', app(CareerReader::class)->forVacancy($view->getData()['vacancy']->id)));
    }
}
