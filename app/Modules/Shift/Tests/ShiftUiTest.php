<?php

use App\Models\User;
use App\Modules\Shift\Models\ShiftCalendarException;
use App\Modules\Shift\Models\ShiftCorrection;
use App\Modules\Shift\Models\ShiftEntry;
use App\Modules\Shift\Models\ShiftPattern;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures;
use Tests\Support\OrgFixtures as O;
use Tests\Support\ShiftFixtures as F;

/*
| UI-SHF-01 (`/schedules`): grid karyawan × tanggal, edit sel, massal, publikasi, template, pola dan libur, impor, serta jadwal karyawan
| (hanya yang terbit). Tanggal 2026-11-02 adalah hari Senin.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    F::boot();
    $this->slot = AssignmentFixtures::slot(['name' => 'Proyek Alfa'], ['name' => 'Site Alfa']);
    $this->andi = F::placed($this->slot, AssignmentFixtures::employee(['full_name' => 'Andi Satu']));
    $this->admin = O::user(['SHF.view', 'SHF.configure', 'SHF.correct', 'SHF.import', 'SHF.publish']);
    $this->night = F::night(['code' => 'MALAM']);
});

afterEach(fn () => Carbon::setTestNow());

function shiftViewer(array $scopes = [['company']]): User
{
    return O::user(['SHF.view'], $scopes);
}

describe('grid', function () {
    it('shows people by dates with zone, overnight and draft markers, within scope', function () {
        $other = AssignmentFixtures::slot(['name' => 'Proyek Beta'], ['name' => 'Site Beta']);
        F::placed($other, AssignmentFixtures::employee(['full_name' => 'Budi Dua']));
        F::draft($this->andi, 0, $this->night);
        $grid = fn (array $query = [], $user = null) => $this->actingAs($user ?? $this->admin)->get(route('shf.index', $query))->assertOk();

        $grid()->assertSee('Andi Satu')->assertSee('Budi Dua')->assertSee('MALAM')->assertSee('22.00')->assertSee(__('shf::shf.ui.next_day'))->assertSee('WIB')
            ->assertSee(__('shf::shf.state.draft'))->assertSee(route('shf.entry', ['employee' => $this->andi->employee_id, 'date' => F::day()]));
        $grid(['site' => $other['site']->id])->assertSee('Budi Dua')->assertDontSee('Andi Satu');
        $grid(['search' => 'tidak-ada'])->assertSee(__('common.ui.empty_no_results_title'));
        $grid(['from' => F::day(700)])->assertSee(__('shf::shf.ui.empty_title'));
        $grid([], shiftViewer([['site', $this->slot['site']->id]]))->assertSee('Andi Satu')->assertDontSee('Budi Dua')->assertDontSee(route('shf.bulk'), false);
        $grid(['from' => 'kacau', 'days' => 999])->assertSee('Andi Satu');
    });

    it('edits one cell: save, see the conflict inline, discard', function () {
        $page = route('shf.entry', ['employee' => $this->andi->employee_id, 'date' => F::day(1)]);
        $form = ['employee_id' => $this->andi->employee_id, 'assignment_id' => $this->andi->id, 'work_date' => F::day(1), 'kind' => 'shift', 'template_id' => $this->night->id];
        $version = fn () => RecordVersion::of(ShiftEntry::whereDate('work_date', F::day(1))->orderBy('revision')->get());

        $this->actingAs($this->admin)->get($page)->assertOk()->assertSee('Andi Satu')->assertSee(__('shf::shf.ui.save_draft'));
        $this->actingAs($this->admin)->post(route('shf.entry.save'), $form + ['version' => $version(), 'key' => 'e1'])->assertSessionHas('feedback.type', 'success');
        $row = ShiftEntry::sole();

        $dawn = F::template(['start_time' => '05:00', 'end_time' => '13:00', 'break_start' => null, 'break_minutes' => 0]);
        $second = ['work_date' => F::day(2), 'template_id' => $dawn->id] + $form;
        $this->actingAs($this->admin)->post(route('shf.entry.save'), $second + ['version' => RecordVersion::of(), 'key' => 'e2'])->assertSessionHasErrors('template_id');

        $this->actingAs($this->admin)->post(route('shf.entry.discard', $row), ['version' => $version(), 'key' => 'x1'])->assertSessionHas('feedback.type', 'success');
        expect($row->fresh()->state)->toBe('discarded');

        $this->actingAs(shiftViewer())->get($page)->assertOk()->assertDontSee(__('shf::shf.ui.save_draft'));
    });
});

describe('publication', function () {
    it('previews, publishes, and sends past dates for approval', function () {
        F::draft($this->andi, 1, $this->night);
        $query = ['from' => F::day(), 'to' => F::day(13)];
        $html = $this->actingAs($this->admin)->get(route('shf.publish', $query))->assertOk()->assertSee('Andi Satu')->assertSee(__('shf::shf.ui.publish_confirm_title'))->getContent();
        preg_match('/name="version" value="([a-f0-9]{64})"/', $html, $found);

        $this->actingAs($this->admin)->post(route('shf.publish.apply'), $query + ['version' => $found[1], 'key' => 'p1'])->assertSessionHas('feedback.type', 'success');
        expect(ShiftEntry::sole()->state)->toBe('published');

        Carbon::setTestNow('2026-11-05 03:00:00');
        F::draft($this->andi, -2, null, ['kind' => 'off']);
        $past = ['from' => F::day(-7), 'to' => F::day(7)];
        $html = $this->actingAs($this->admin)->get(route('shf.publish', $past))->assertSee(__('shf::shf.ui.past_title', ['count' => 1]))->getContent();
        preg_match('#<form[^>]*action="'.preg_quote(route('shf.corrections.submit'), '#').'".*?name="version" value="([a-f0-9]{64})"#s', $html, $found);

        $this->actingAs($this->admin)->post(route('shf.corrections.submit'), $past + ['version' => $found[1], 'reason' => 'Salah input', 'key' => 'c1'])->assertSessionHas('feedback.type', 'success');
        $correction = ShiftCorrection::sole();
        $this->actingAs($this->admin)->get(route('shf.corrections.show', $correction))->assertOk()->assertSee($correction->number())->assertSee('Salah input')->assertSee('Andi Satu')->assertSee('MALAM');
    });

    it('plans a group in bulk and saves it', function () {
        $query = ['from' => F::day(), 'to' => F::day(2), 'mode' => 'shift', 'template_id' => $this->night->id, 'site_id' => $this->slot['site']->id, 'preview' => 1];
        $this->actingAs($this->admin)->get(route('shf.bulk'))->assertOk()->assertDontSee('name="version"', false);
        $html = $this->actingAs($this->admin)->get(route('shf.bulk', $query))->assertOk()->assertSee('Andi Satu')->assertSee(__('shf::shf.ui.bulk_apply', ['count' => 3]))->getContent();
        preg_match('/name="version" value="([a-f0-9]{64})"/', $html, $found);

        $this->actingAs($this->admin)->post(route('shf.bulk.apply'), $query + ['version' => $found[1], 'key' => 'b1'])->assertSessionHas('feedback.type', 'success');
        expect(ShiftEntry::count())->toBe(3);

        $this->actingAs($this->admin)->get(route('shf.bulk', ['preview' => 1, 'from' => F::day(), 'to' => F::day(), 'mode' => 'shift']))->assertOk()->assertSee(__('shf::shf.errors.template'));
        $this->actingAs($this->admin)->get(route('shf.bulk', ['employee_numbers' => 'EMP-TIDAKADA', 'preview' => 1] + $query))->assertOk()->assertSee(__('shf::shf.errors.group_unknown'));
    });
});

describe('masters and import', function () {
    it('manages templates from the page', function () {
        $this->actingAs($this->admin)->post(route('shf.templates.store'), F::templateData(['code' => 'SIANG', 'name' => 'Shift Siang', 'start_time' => '13:00', 'end_time' => '21:00', 'break_start' => '17:00', 'key' => 't1']))
            ->assertSessionHas('feedback.type', 'success');
        $template = ShiftTemplate::where('code', 'SIANG')->sole();
        $this->actingAs($this->admin)->get(route('shf.templates'))->assertOk()->assertSee('Shift Siang')->assertSee('13.00')->assertSee('MALAM');
        $this->actingAs($this->admin)->post(route('shf.templates.deactivate', $template), ['reason' => 'Tidak dipakai', 'key' => 't2'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs(shiftViewer())->get(route('shf.templates'))->assertOk()->assertDontSee(__('shf::shf.ui.add_template'));
    });

    it('manages patterns and exception dates from the page', function () {
        $this->actingAs($this->admin)->post(route('shf.patterns.store'), ['code' => 'ROT1', 'name' => 'Rotasi Malam', 'days' => 'malam, OFF,malam', 'key' => 'r1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($this->admin)->post(route('shf.patterns.store'), ['code' => 'ROT2', 'name' => 'Salah', 'days' => 'TIDAKADA', 'key' => 'r2'])->assertSessionHasErrors('days');
        $this->actingAs($this->admin)->post(route('shf.exceptions.store'), ['date' => F::day(3), 'name' => 'Libur Contoh', 'key' => 'h1'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($this->admin)->get(route('shf.patterns'))->assertOk()->assertSee('Rotasi Malam')->assertSee('MALAM, OFF, MALAM')->assertSee('Libur Contoh');
        $this->actingAs($this->admin)->post(route('shf.patterns.deactivate', ShiftPattern::sole()), ['reason' => 'Selesai', 'key' => 'r3'])->assertSessionHas('feedback.type', 'success');
        $this->actingAs($this->admin)->post(route('shf.exceptions.deactivate', ShiftCalendarException::sole()), ['reason' => 'Batal', 'key' => 'h2'])->assertSessionHas('feedback.type', 'success');
    });

    it('imports a CSV file after a preview', function () {
        $csv = "employee_number,work_date,template_code\n{$this->andi->employee->employee_number},".F::day(1).",MALAM\n";
        $response = $this->actingAs($this->admin)->post(route('shf.import.preview'), ['file' => UploadedFile::fake()->createWithContent('jadwal.csv', $csv)])->assertRedirect();
        $url = $response->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('Andi Satu')->assertSee(__('shf::shf.ui.import_apply', ['count' => 1]));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->post(route('shf.import.apply'), ['token' => $query['token'], 'key' => 'i1'])->assertSessionHas('feedback.type', 'success');
        expect(ShiftEntry::sole()->source)->toBe('import');
        $this->actingAs(O::user(['SHF.view', 'SHF.import']))->get($url)->assertOk()->assertDontSee('Andi Satu'); // preview milik pengunggah saja
        $this->actingAs($this->admin)->post(route('shf.import.preview'), ['file' => UploadedFile::fake()->createWithContent('jadwal.xlsx', 'x')])->assertSessionHasErrors('file');
    });
});

describe('employee portal', function () {
    it('shows only their own published schedule', function () {
        $user = F::portalUser();
        $this->andi->employee->update(['user_id' => $user->id]);
        $budi = F::placed($this->slot);
        F::published($this->andi, 0, $this->night);
        F::published($budi, 1, F::template(['code' => 'PUNYABUDI']));
        F::draft($this->andi, 2, F::template(['code' => 'DRAFKU']));

        $this->actingAs($user)->get(route('shf.mine'))->assertOk()->assertSee('MALAM')->assertSee('22.00')->assertSee(__('shf::shf.ui.next_day'))->assertSee('WIB')->assertSee('Site Alfa')
            ->assertDontSee('DRAFKU')->assertDontSee('PUNYABUDI')->assertSee(__('shf::shf.ui.today'));
        $this->actingAs($user)->get(route('shf.index'))->assertForbidden();
    });

    it('explains when the account is not linked to an employee', function () {
        $user = F::portalUser();

        $this->actingAs($user)->get(route('shf.mine'))->assertOk()->assertSee(__('shf::shf.ui.mine_unlinked_title'));
    });
});

it('renders in English', function () {
    $this->admin->forceFill(['locale' => 'en'])->save();
    F::draft($this->andi, 0, $this->night);

    foreach (['shf.index', 'shf.publish', 'shf.bulk', 'shf.templates', 'shf.patterns', 'shf.import'] as $name) {
        $this->actingAs($this->admin)->get(route($name))->assertOk()->assertDontSee('shf::shf.', false);
    }
});
