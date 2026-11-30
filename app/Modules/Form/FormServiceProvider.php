<?php

namespace App\Modules\Form;

use App\Modules\Config\Parameters;
use App\Support\Module\ModuleServiceProvider;

class FormServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'frm';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // Pagar teknis sementara; jumlah foto per jenis laporan belum diputuskan. TODO-DEC-03
            'frm.max_photos_per_field' => ['value' => 10, 'dec' => 'DEC-03', 'note' => 'Jumlah foto terbanyak yang boleh diatur pada satu field', 'min' => 1, 'max' => 50],
        ]));
    }
}
