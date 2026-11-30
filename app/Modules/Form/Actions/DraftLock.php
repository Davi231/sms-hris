<?php

namespace App\Modules\Form\Actions;

use App\Modules\Form\Models\FormTemplate;
use App\Modules\Form\Models\FormTemplateVersion;
use Illuminate\Validation\ValidationException;

/** Urutan kunci semua aksi FRM: template (induk) dulu, baru versi. Dipanggil di dalam transaksi. */
trait DraftLock
{
    protected function lockTemplate(int $id): FormTemplate
    {
        return FormTemplate::query()->lockForUpdate()->findOrFail($id);
    }

    /** @return array{0: FormTemplate, 1: FormTemplateVersion} */
    protected function lockDraft(FormTemplateVersion $version): array
    {
        $template = $this->lockTemplate($version->template_id);
        $draft = FormTemplateVersion::query()->lockForUpdate()->findOrFail($version->id);

        if ($draft->status !== 'draft') {
            throw ValidationException::withMessages(['version' => __('frm::frm.errors.not_draft')]);
        }

        return [$template, $draft];
    }
}
