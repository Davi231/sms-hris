<?php

namespace App\Modules\Organization;

use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Config\Parameters;
use App\Modules\Organization\Listeners\ApplyOrgOutcome;
use App\Support\Module\ModuleServiceProvider;
use App\Support\Scope\SubordinateResolver;
use Illuminate\Support\Facades\Event;

class OrganizationServiceProvider extends ModuleServiceProvider
{
    protected function namespace(): string
    {
        return 'org';
    }

    public function register(): void
    {
        $this->app->singleton(OrgGraph::class);
        $this->app->singleton(OrgReferences::class);
        // Scope `subordinates` memakai tautan atasan (menggantikan NullSubordinateResolver dari Access).
        $this->app->singleton(SubordinateResolver::class, OrgSubordinateResolver::class);

        $this->callAfterResolving(Parameters::class, fn (Parameters $parameters) => $parameters->register([
            // TODO-DEC-01: struktur organisasi dan hierarki supervisor belum diputuskan
            'org.subordinates_transitive' => ['value' => true, 'dec' => 'DEC-01', 'note' => 'Bawahan = langsung dan tidak langsung (seluruh rantai)', 'critical' => true],
            'org.unit_scope_includes_descendants' => ['value' => false, 'dec' => 'DEC-01', 'note' => 'Scope unit juga mencakup sub-unit pada pencocokan objek', 'critical' => true],
            'org.max_depth' => ['value' => 10, 'dec' => 'DEC-01', 'note' => 'Kedalaman hierarki unit/atasan maksimum (pagar teknis)', 'min' => 1, 'max' => 50, 'critical' => true],
        ]));

        $this->callAfterResolving(ApprovalTypes::class, function (ApprovalTypes $types) {
            foreach (['org.unit', 'org.position', 'org.supervisor'] as $type) {
                $types->register($type);
            }
        });
    }

    protected function bootModule(): void
    {
        Event::listen(ApprovalSubmitted::class, [ApplyOrgOutcome::class, 'submitted']);
        Event::listen(ApprovalFinalized::class, [ApplyOrgOutcome::class, 'finalized']);
    }
}
