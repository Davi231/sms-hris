<?php

namespace App\Modules\ClientPortal;

use App\Modules\Config\Parameters;
use App\Support\Module\ModuleServiceProvider;

class ClientPortalServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'cpt';
    }

    public function register(): void
    {
        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            'cpt.show_employee_names' => ['value' => false, 'dec' => 'DEC-09', 'note' => 'Tampilkan nama karyawan di portal klien (selain itu nomor karyawan)', 'type' => 'bool', 'critical' => true], // TODO-DEC-09
        ]));
    }
}
