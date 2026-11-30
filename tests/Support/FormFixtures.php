<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Form\Actions\AssignFormTemplate;
use App\Modules\Form\Actions\CreateFormTemplate;
use App\Modules\Form\Actions\PublishFormVersion;
use App\Modules\Form\Actions\SaveFormField;
use App\Modules\Form\Actions\StartFormDraft;
use App\Modules\Form\Models\FormAssignment;
use App\Modules\Form\Models\FormField;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Form\Models\FormTemplateVersion;

/** Pembantu test FRM. Contoh template bukan template layanan client (DEC-03). Waktu bawaan 2026-11-02 (Senin) 07.30 WIB. */
final class FormFixtures
{
    public static function boot(): void
    {
        AssignmentFixtures::boot();
    }

    public static function admin(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['FRM.view', 'FRM.configure', 'FRM.assign'], $scopes);
    }

    public static function publisher(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['FRM.view', 'FRM.publish'], $scopes);
    }

    public static function viewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['FRM.view'], $scopes);
    }

    public static function template(array $data = [], ?User $actor = null): FormTemplate
    {
        return app(CreateFormTemplate::class)->handle($actor ?? self::admin(), $data + ['code' => 'FRM'.random_int(1000, 999999), 'name' => 'Laporan Contoh', 'description' => null], 'ft-'.uniqid());
    }

    public static function draft(FormTemplate $template): FormTemplateVersion
    {
        return $template->fresh()->draft();
    }

    public static function field(FormTemplate $template, array $data = [], ?User $actor = null): FormField
    {
        return app(SaveFormField::class)->handle($actor ?? self::admin(), self::draft($template), null, $data + ['type' => 'text', 'label' => 'Catatan', 'required' => false], 'ff-'.uniqid());
    }

    public static function newDraft(FormTemplate $template): FormTemplateVersion
    {
        return app(StartFormDraft::class)->handle(self::admin(), $template->fresh(), 'fd-'.uniqid());
    }

    public static function publish(FormTemplate $template, ?string $from = null, ?User $actor = null): FormTemplateVersion
    {
        return app(PublishFormVersion::class)->handle($actor ?? self::publisher(), self::draft($template), ['effective_from' => $from ?? ShiftFixtures::day(), 'note' => 'Terbit uji'], 'fp-'.uniqid());
    }

    /** Template terbit dengan field yang diberikan. @param list<array<string, mixed>> $fields */
    public static function published(array $fields = [['type' => 'text', 'label' => 'Catatan']], array $data = []): FormTemplate
    {
        $template = self::template($data);

        foreach ($fields as $field) {
            self::field($template, $field);
        }

        self::publish($template);

        return $template->fresh();
    }

    public static function assign(FormTemplate $template, string $type, int $target, array $data = [], ?User $actor = null): ?FormAssignment
    {
        return app(AssignFormTemplate::class)->handle($actor ?? self::admin(), $template->fresh(), $data + ['target_type' => $type, 'target_id' => $target, 'starts_on' => ShiftFixtures::day(), 'ends_on' => null], 'fa-'.uniqid());
    }
}
