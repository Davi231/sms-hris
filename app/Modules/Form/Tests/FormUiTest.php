<?php

use App\Modules\Form\Models\FormAssignment;
use App\Modules\Form\Models\FormField;
use App\Modules\Form\Models\FormTemplate;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures as P;
use Tests\Support\FormFixtures as F;
use Tests\Support\ProjectFixtures;
use Tests\Support\ShiftFixtures as S;

/*
| UI-FRM-01 (`/form-templates`, Management): daftar, susun draf (tambah, urutkan, hapus field), preview lebar ponsel, terbit, pensiun,
| penugasan, dan pencarian template yang berlaku bagi seorang karyawan.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
});

afterEach(fn () => Carbon::setTestNow());

function frmVersion(string $html, string $action): string
{
    expect(preg_match('#<form[^>]*action="'.preg_quote($action, '#').'"[^>]*>(.*?)</form>#s', $html, $form))->toBe(1, "formulir {$action} tidak ada");
    expect(preg_match('/name="version" value="([a-f0-9]{64})"/', $form[1], $found))->toBe(1);

    return $found[1];
}

it('lists templates, distinguishing none from no match, from the Work menu', function () {
    $viewer = F::viewer();
    $this->actingAs($viewer)->get(route('frm.index'))->assertOk()->assertSee(__('frm::frm.ui.empty_title'))->assertSee('href="'.route('frm.index').'"', false)->assertDontSee(route('frm.create'));

    F::published(data: ['code' => 'LAP-SPG', 'name' => 'Laporan SPG']);
    F::template(['code' => 'LAP-CS', 'name' => 'Checklist Kebersihan']);
    $this->get(route('frm.index'))->assertSee('LAP-SPG')->assertSee('Checklist Kebersihan')->assertSee(__('frm::frm.status.published'))->assertSee(__('frm::frm.status.draft'));
    $this->get(route('frm.index', ['search' => 'spg']))->assertSee('Laporan SPG')->assertDontSee('Checklist Kebersihan');
    $this->get(route('frm.index', ['status' => 'retired']))->assertSee(__('common.ui.empty_no_results_title'));
});

it('creates a template and builds its draft field by field', function () {
    $admin = F::admin();
    $this->actingAs($admin)->get(route('frm.create'))->assertOk()->assertSee('name="code"', false);
    $this->actingAs($admin)->from(route('frm.create'))->post(route('frm.store'), ['code' => 'x', 'name' => 'A', 'key' => 'c0'])->assertSessionHasErrors('code');
    $this->post(route('frm.store'), ['code' => 'lap-spg', 'name' => 'Laporan SPG', 'description' => '', 'key' => 'c1'])->assertSessionHas('feedback.type', 'success');
    $template = FormTemplate::sole();

    $this->actingAs($admin)->get(route('frm.show', $template))->assertOk()->assertSee(__('frm::frm.ui.no_fields_title'))->assertSee('action="'.route('frm.fields.store', $template).'"', false)
        ->assertDontSee('action="'.route('frm.publish', $template).'"', false);
    $this->post(route('frm.fields.store', $template), ['type' => 'number', 'label' => 'Unit terjual', 'required' => '1', 'min' => '0', 'key' => 'f1'])->assertSessionHas('feedback.type', 'success');
    $this->post(route('frm.fields.store', $template), ['type' => 'photo', 'label' => 'Foto rak', 'required' => '1', 'min_photos' => '2', 'max_photos' => '3', 'key' => 'f2'])->assertSessionHas('feedback.type', 'success');
    $this->from(route('frm.show', $template))->post(route('frm.fields.store', $template), ['type' => 'choice', 'label' => 'Stok', 'options' => 'Ada', 'key' => 'f3'])->assertSessionHasErrors('options');

    [$first, $second] = FormField::orderBy('position')->get()->all();
    $html = $this->get(route('frm.show', $template))->assertSee('Unit terjual')->assertSee('Foto rak')->assertSee(__('frm::frm.ui.rule_photos', ['min' => 2, 'max' => 3]))->getContent();
    $this->post(route('frm.fields.move', [$template, $second]), ['direction' => 'up', 'version' => frmVersion($html, route('frm.fields.move', [$template, $first])), 'key' => 'm1'])->assertSessionHas('feedback.type', 'success');
    expect($second->fresh()->position)->toBe(1);

    $edit = $this->get(route('frm.fields.edit', [$template, $first]))->assertOk()->assertSee('value="Unit terjual"', false)->getContent();
    $this->post(route('frm.fields.update', [$template, $first]), ['type' => 'number', 'label' => 'Unit', 'max' => '100', 'version' => frmVersion($edit, route('frm.fields.update', [$template, $first])), 'key' => 'u1'])
        ->assertSessionHas('feedback.type', 'success')->assertRedirect(route('frm.show', $template));
    $html = $this->get(route('frm.show', $template))->getContent();
    $this->post(route('frm.fields.remove', [$template, $first]), ['version' => frmVersion($html, route('frm.fields.remove', [$template, $first])), 'key' => 'r1', 'reason' => 'Tidak perlu'])->assertSessionHas('feedback.type', 'success');
    expect(FormField::count())->toBe(1);

    $html = $this->get(route('frm.show', $template))->getContent();
    $this->post(route('frm.draft.update', $template), ['name' => 'Laporan SPG Harian', 'description' => 'Ringkas', 'version' => frmVersion($html, route('frm.draft.update', $template)), 'key' => 'n1'])->assertSessionHas('feedback.type', 'success');
    $this->get(route('frm.show', $template))->assertSee('Laporan SPG Harian');
});

it('previews the form at phone width with disabled inputs for every type', function () {
    $template = F::template();
    foreach ([['type' => 'text', 'label' => 'Catatan', 'required' => true], ['type' => 'number', 'label' => 'Jumlah', 'max' => '10'], ['type' => 'choice', 'label' => 'Kondisi', 'options' => "Baik\nRusak"],
        ['type' => 'checklist', 'label' => 'Tugas', 'options' => 'Lantai'], ['type' => 'date', 'label' => 'Tanggal cek'], ['type' => 'photo', 'label' => 'Foto', 'max_photos' => 2]] as $field) {
        F::field($template, $field);
    }

    $html = $this->actingAs(F::viewer())->get(route('frm.preview', [$template, F::draft($template)]))->assertOk()->assertSee('max-w-[390px]', false)
        ->assertSee('Catatan')->assertSee('Baik')->assertSee('Lantai')->assertSee(__('frm::frm.ui.preview_only'))->getContent();
    expect(substr_count($html, 'data-preview-field'))->toBe(6)->and($html)->toContain('type="number"', 'type="radio"', 'type="checkbox"', 'type="date"', 'type="file"', 'disabled');
});

it('publishes with a date and a note, then offers a new draft, and retires', function () {
    $template = F::template(['name' => 'Laporan Harian']);
    F::field($template);
    $publisher = F::publisher();

    $html = $this->actingAs($publisher)->get(route('frm.show', $template))->assertOk()->assertSee('name="effective_from"', false)->assertDontSee('action="'.route('frm.fields.store', $template).'"', false)->getContent();
    $version = frmVersion($html, route('frm.publish', $template));
    $this->from(route('frm.show', $template))->post(route('frm.publish', $template), ['effective_from' => S::day(-1), 'reason' => 'Mulai dipakai', 'version' => $version, 'key' => 'p0'])->assertSessionHasErrors('effective_from');
    $this->post(route('frm.publish', $template), ['effective_from' => S::day(), 'reason' => 'Mulai dipakai', 'version' => $version, 'key' => 'p1'])->assertSessionHas('feedback.type', 'success');

    $this->get(route('frm.show', $template))->assertSee(__('frm::frm.status.published'))->assertSee('Mulai dipakai')->assertDontSee('action="'.route('frm.publish', $template).'"', false);
    $admin = F::admin();
    $this->actingAs($admin)->get(route('frm.show', $template))->assertSee('action="'.route('frm.draft.start', $template).'"', false);
    $this->post(route('frm.draft.start', $template), ['key' => 'd1'])->assertSessionHas('feedback.type', 'success');
    $html = $this->get(route('frm.show', $template))->getContent();
    $this->post(route('frm.draft.discard', $template), ['reason' => 'Salah mulai', 'version' => frmVersion($html, route('frm.draft.discard', $template)), 'key' => 'x1'])->assertSessionHas('feedback.type', 'success');

    $html = $this->actingAs($publisher)->get(route('frm.show', $template))->getContent();
    $this->post(route('frm.retire', $template), ['reason' => 'Diganti template lain', 'version' => frmVersion($html, route('frm.retire', $template)), 'key' => 'q1'])->assertSessionHas('feedback.type', 'success');
    $this->get(route('frm.show', $template))->assertSee(__('frm::frm.status.retired'))->assertSee('Diganti template lain');
});

it('assigns to a service, a project, and a person, then ends them', function () {
    $slot = P::slot(['name' => 'Proyek Mawar']);
    $employee = P::employee(['full_name' => 'Budi Dua']);
    P::place($employee, $slot);
    $template = F::published(data: ['code' => 'LAP-A']);
    $admin = F::admin();
    $store = fn (array $data) => $this->actingAs($admin)->from(route('frm.show', $template))->post(route('frm.assignments.store', $template), $data + ['starts_on' => S::day(), 'ends_on' => '', 'key' => 'as-'.uniqid()]);

    $this->actingAs($admin)->get(route('frm.show', $template))->assertSee(__('frm::frm.ui.assignments_empty'))->assertSee('name="employee_number"', false);
    $store(['target_type' => 'employee', 'employee_number' => 'EMP-TIDAKADA'])->assertSessionHasErrors('employee_number');
    $store(['target_type' => 'service', 'service_type_id' => $slot['project']->service_type_id])->assertSessionHas('feedback.type', 'success');
    $store(['target_type' => 'project', 'project_id' => $slot['project']->id])->assertSessionHas('feedback.type', 'success');
    $store(['target_type' => 'employee', 'employee_number' => $employee->employee_number, 'starts_on' => S::day(3)])->assertSessionHas('feedback.type', 'success');
    expect(FormAssignment::count())->toBe(3);

    $this->actingAs($admin)->get(route('frm.show', $template))->assertSee('Proyek Mawar')->assertSee('Budi Dua')->assertSee(__('frm::frm.ui.cancel_assignment'))->assertSee(__('frm::frm.ui.end_assignment'));
    [$running, $future] = [FormAssignment::where('target_type', 'project')->sole(), FormAssignment::where('target_type', 'employee')->sole()];
    $this->post(route('frm.assignments.end', [$template, $running]), ['ends_on' => S::day(2), 'reason' => 'Proyek selesai', 'version' => RecordVersion::of($running), 'key' => 'e1'])->assertSessionHas('feedback.type', 'success');
    $this->post(route('frm.assignments.end', [$template, $future]), ['reason' => 'Salah sasaran', 'version' => RecordVersion::of($future->fresh()), 'key' => 'e2'])->assertSessionHas('feedback.type', 'success');
    expect($running->fresh()->ends_on->toDateString())->toBe(S::day(2))->and($future->fresh()->status)->toBe('cancelled');

    $this->get(route('frm.applicable', ['number' => $employee->employee_number, 'date' => S::day()]))->assertOk()->assertSee('LAP-A')->assertSee(__('frm::frm.level.project'));
    $this->get(route('frm.applicable', ['number' => $employee->employee_number, 'date' => S::day(200)]))->assertSee(__('frm::frm.ui.applicable_none'));
    $this->get(route('frm.applicable'))->assertOk()->assertSee('name="number"', false);
});

it('shows a project-scoped user only the assignments inside the scope', function () {
    $mine = P::slot(['name' => 'Proyek Sendiri']);
    $other = P::slot(['name' => 'Proyek Orang Lain']);
    $template = F::published();
    F::assign($template, 'project', $mine['project']->id);
    F::assign($template, 'project', $other['project']->id);
    F::assign($template, 'service', ProjectFixtures::service());
    $scoped = F::admin([['project', $mine['project']->id]]);

    $this->actingAs($scoped)->get(route('frm.show', $template))->assertOk()->assertSee('Proyek Sendiri')->assertDontSee('Proyek Orang Lain')->assertDontSee('action="'.route('frm.fields.store', $template).'"', false);
    $this->actingAs(F::viewer())->get(route('frm.show', $template))->assertSee('Proyek Orang Lain')->assertDontSee('action="'.route('frm.assignments.store', $template).'"', false);
});

it('renders in English', function () {
    $user = F::viewer();
    $user->forceFill(['locale' => 'en'])->save();
    F::published(data: ['name' => 'Daily report']);

    $this->actingAs($user)->get(route('frm.index'))->assertOk()->assertSee('Report templates');
});
