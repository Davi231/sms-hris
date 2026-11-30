<?php

namespace App\Modules\Kpi\Actions;

use App\Modules\Kpi\KpiRules;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Modules\Kpi\Models\KpiTemplateVersion;

/** Urutan kunci aksi template: template (induk) dulu, baru versi. Dipanggil di dalam transaksi. */
trait DraftLock
{
    protected function lockTemplate(int $id): KpiTemplate
    {
        return KpiTemplate::query()->lockForUpdate()->findOrFail($id);
    }

    /** @return array{0: KpiTemplate, 1: KpiTemplateVersion} */
    protected function lockDraft(KpiTemplateVersion $version): array
    {
        $template = $this->lockTemplate($version->template_id);
        $draft = KpiTemplateVersion::query()->lockForUpdate()->findOrFail($version->id);

        if ($draft->status !== 'draft') {
            KpiRules::fail('draft', 'not_draft');
        }

        return [$template, $draft];
    }
}
