<?php

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Support\Audit\AuditLog;
use App\Support\Concurrency\RecordVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as F;
use Tests\Support\ShiftFixtures as S;

/*
| UI-ATT-01: portal Employee (`/employee/attendance`: clock, riwayat, koreksi; kartu beranda) dan Management (`/attendance`: daftar, tinjauan,
| rincian, rekap, ekspor, koreksi, impor, kebijakan). Sukses hanya setelah server mengonfirmasi.
*/

beforeEach(function () {
    Carbon::setTestNow(F::NOW);
    F::boot();
    $this->me = F::worker(AssignmentFixtures::slot(['name' => 'Proyek Alfa'], ['name' => 'Site Alfa']));
    $this->me['employee']->update(['full_name' => 'Andi Satu']);
    $this->shift = F::shift($this->me);
});

afterEach(fn () => Carbon::setTestNow());

describe('employee portal', function () {
    it('shows today shift, clocks in and out, and never claims success without the server', function () {
        $user = $this->me['user'];
        $page = fn () => $this->actingAs($user)->get(route('att.mine'))->assertOk();

        $page()->assertSee('Site Alfa')->assertSee('08.00')->assertSee('WIB')->assertSee(__('att::att.ui.clock_in'))->assertSee('data-clock-form', false)
            ->assertDontSee('name="photo"', false);
        $this->get(route('employee.home'))->assertOk()->assertSee(route('att.mine'), false)->assertSee(__('att::att.ui.clock_in'));

        $this->actingAs($user)->from(route('att.mine'))->post(route('att.clock'), ['type' => 'in', 'latitude' => '', 'longitude' => '', 'key' => 'u1'])->assertSessionHasErrors('location');
        expect(AttendanceRecord::count())->toBe(0);

        $this->actingAs($user)->post(route('att.clock'), ['type' => 'in', 'key' => 'u2'] + F::INSIDE)->assertSessionHas('feedback.type', 'success')->assertRedirect(route('att.mine'));
        $this->actingAs($user)->post(route('att.clock'), ['type' => 'in', 'key' => 'u2'] + F::INSIDE)->assertSessionHas('feedback.type', 'info');
        $page()->assertSee(__('att::att.ui.clock_out'))->assertSee('07.30')->assertSee(__('att::att.status.in_progress'));

        Carbon::setTestNow('2026-11-02 09:00:00');
        $this->actingAs($user)->post(route('att.clock'), ['type' => 'out', 'key' => 'u3'] + F::INSIDE)->assertSessionHas('feedback.type', 'success');
        $page()->assertSee(__('att::att.status.present'))->assertDontSee('data-clock-form', false)->assertSee(route('att.mine.correction', ['date' => S::day()]), false);
    });

    it('asks for a selfie only where the site requires it', function () {
        F::requireSelfie($this->me['slot']['site']->id);

        $this->actingAs($this->me['user'])->get(route('att.mine'))->assertSee('name="photo"', false)->assertSee('capture="user"', false);
        $this->actingAs($this->me['user'])->post(route('att.clock'), ['type' => 'in', 'key' => 's1', 'photo' => F::selfie()] + F::INSIDE)->assertSessionHas('feedback.type', 'success');
    });

    it('explains why clocking is not possible', function () {
        $idle = F::worker();

        $this->actingAs($idle['user'])->get(route('att.mine'))->assertSee(__('att::att.errors.no_schedule'))->assertDontSee('data-clock-form', false);
        $this->actingAs(F::portalUser())->get(route('att.mine'))->assertSee(__('att::att.ui.unlinked_title'));
    });

    it('sends a correction for itself only', function () {
        $other = F::worker();
        Carbon::setTestNow('2026-11-02 10:00:00');

        $this->actingAs($this->me['user'])->get(route('att.mine.correction', ['date' => S::day()]))->assertOk()->assertSee('name="evidence"', false);
        $this->actingAs($this->me['user'])->post(route('att.mine.correction.store'), ['employee_id' => $other['employee']->id, 'work_date' => S::day(), 'clock_in' => '08:00', 'clock_out' => '16:00',
            'reason' => 'Ponsel mati', 'evidence' => F::selfie('bukti.jpg'), 'key' => 'm1'])->assertSessionHas('feedback.type', 'success');

        expect(AttendanceCorrection::sole()->employee_id)->toBe($this->me['employee']->id);
        $this->actingAs($this->me['user'])->get(route('att.mine'))->assertSee('Ponsel mati')->assertSee(__('att::att.state.in_review'));
        $this->actingAs($other['user'])->get(route('att.mine'))->assertDontSee('Ponsel mati')->assertDontSee('Andi Satu');
    });
});

describe('management', function () {
    beforeEach(function () {
        $this->other = F::worker(AssignmentFixtures::slot(['name' => 'Proyek Beta'], ['name' => 'Site Beta']));
        $this->other['employee']->update(['full_name' => 'Budi Dua']);
        F::shift($this->other);
        $this->record = F::clock($this->me, 'in', F::OUTSIDE);
    });

    it('lists scheduled people with their status, filtered within scope', function () {
        $viewer = F::viewer();
        $list = fn (array $query = [], ?User $user = null) => $this->actingAs($user ?? $viewer)->get(route('att.index', $query))->assertOk();

        $list()->assertSee('Andi Satu')->assertSee('Budi Dua')->assertSee(__('att::att.status.scheduled'))->assertSee(__('att::att.exception.outside_radius'));
        $list(['review' => 1])->assertSee('Andi Satu')->assertDontSee('Budi Dua');
        $list(['status' => 'scheduled'])->assertSee('Budi Dua')->assertDontSee('Andi Satu');
        $list(['site' => $this->other['placement']->site_id])->assertDontSee('Andi Satu');
        $list(['search' => 'tidak-ada'])->assertSee(__('common.ui.empty_no_results_title'));
        $list(['from' => S::day(300), 'to' => S::day(300)])->assertSee(__('att::att.ui.empty_title'));
        $list(['from' => S::day(), 'to' => S::day(400)])->assertSee(__('att::att.errors.range', ['days' => 62]));
        $list([], F::viewer([['site', $this->me['placement']->site_id]]))->assertSee('Andi Satu')->assertDontSee('Budi Dua')->assertDontSee('name="decision"', false);
    });

    it('reviews from the list and refuses a stale version', function () {
        Carbon::setTestNow('2026-11-02 09:00:00');
        F::clock($this->me, 'out');
        $boss = F::reviewer();
        $old = RecordVersion::of($this->record->fresh());
        $this->actingAs($boss)->get(route('att.index'))->assertSee('name="records['.$this->record->id.']"', false)->assertSee('value="'.$old.'"', false);

        $this->actingAs($boss)->post(route('att.review'), ['records' => [$this->record->id => $old], 'decision' => 'validate', 'key' => 'r1'])->assertSessionHas('feedback.type', 'success');
        expect($this->record->fresh()->state)->toBe('validated');
        $this->actingAs($boss)->from(route('att.index'))->post(route('att.review'), ['records' => [$this->record->id => $old], 'decision' => 'reject', 'note' => 'x', 'key' => 'r2'])->assertSessionHasErrors('version');
        $this->actingAs($boss)->post(route('att.review'), ['decision' => 'validate', 'key' => 'r3'])->assertSessionHasErrors('records');
    });

    it('shows the evidence, and serves the photo only through a signed link with an audit entry', function () {
        F::requireSelfie($this->me['placement']->site_id);
        Carbon::setTestNow('2026-11-02 09:00:00');
        F::clock($this->me, 'out', ['photo' => F::selfie()]);
        $event = $this->record->events()->get()->last();
        $viewer = F::viewer();

        $this->actingAs($viewer)->get(route('att.show', $this->record))->assertOk()->assertSee('Andi Satu')->assertSee('openstreetmap', false)->assertSee('signature=', false);
        $this->actingAs($viewer)->get(route('att.photo', $event))->assertForbidden();

        $url = URL::temporarySignedRoute('att.photo', now()->addMinutes(5), ['event' => $event->id]);
        $this->actingAs($viewer)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        expect(AuditLog::where('action', 'attendance.photo.viewed')->sole()->critical)->toBeTrue();
        Carbon::setTestNow('2026-11-02 09:20:00');
        $this->actingAs($viewer)->get($url)->assertForbidden();
    });

    it('summarises a period and downloads the CSV', function () {
        $admin = F::admin();
        $query = ['from' => S::day(), 'to' => S::day()];

        $this->actingAs($admin)->get(route('att.recap', $query))->assertOk()->assertSee('Andi Satu')->assertSee(__('att::att.status.in_progress'))->assertSee(route('att.export', $query));
        $response = $this->actingAs($admin)->get(route('att.export', $query))->assertOk();
        expect($response->headers->get('Content-Type'))->toContain('text/csv')->and($response->streamedContent())->toContain('employee_number', 'Andi Satu');
        $this->actingAs(F::viewer())->get(route('att.recap', $query))->assertDontSee(route('att.export'), false);
    });

    it('handles corrections for others, with evidence behind a signed link', function () {
        Carbon::setTestNow('2026-11-02 10:00:00');
        $admin = F::admin();
        $number = $this->me['employee']->employee_number;

        $this->actingAs($admin)->get(route('att.corrections.create', ['number' => $number, 'date' => S::day()]))->assertOk()->assertSee('Andi Satu');
        $this->actingAs($admin)->get(route('att.corrections.create', ['number' => 'EMP-999999', 'date' => S::day()]))->assertSee(__('att::att.errors.import_unknown'));
        $this->actingAs($admin)->post(route('att.corrections.store'), ['employee_id' => $this->me['employee']->id, 'work_date' => S::day(), 'clock_out' => '16:00', 'reason' => 'Baterai habis',
            'evidence' => F::selfie('bukti.jpg'), 'key' => 'c1'])->assertSessionHas('feedback.type', 'success');
        $correction = AttendanceCorrection::sole();

        $this->actingAs($admin)->get(route('att.corrections'))->assertOk()->assertSee($correction->number())->assertSee('Andi Satu');
        $this->actingAs($admin)->get(route('att.corrections.show', $correction))->assertOk()->assertSee('Baterai habis')->assertSee('16.00')->assertSee('signature=', false);
        $this->actingAs($admin)->get(URL::temporarySignedRoute('att.corrections.evidence', now()->addMinutes(5), ['correction' => $correction->id]))->assertOk();
        expect(AuditLog::where('action', 'attendance.evidence.viewed')->count())->toBe(1);
    });

    it('imports a CSV after a preview and saves a site policy', function () {
        $admin = F::admin();
        Carbon::setTestNow('2026-11-02 10:00:00');
        $csv = "employee_number,work_date,clock_in,clock_out\n{$this->other['employee']->employee_number},".S::day().",08:00,16:00\n";
        $url = $this->actingAs($admin)->post(route('att.import.preview'), ['file' => UploadedFile::fake()->createWithContent('absen.csv', $csv)])->assertRedirect()->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('Budi Dua')->assertSee(__('att::att.ui.import_apply', ['count' => 1]));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->post(route('att.import.apply'), ['token' => $query['token'], 'key' => 'i1'])->assertSessionHas('feedback.type', 'success');
        expect(AttendanceRecord::where('source', 'import')->count())->toBe(1);

        $site = $this->me['placement']->site_id;
        $this->actingAs($admin)->get(route('att.policies'))->assertOk()->assertSee('Site Alfa')->assertSee(__('att::att.ui.selfie_off'));
        $this->actingAs($admin)->post(route('att.policies.store'), ['site_id' => $site, 'selfie_required' => 1, 'effective_from' => S::day(), 'reason' => 'Wajib', 'version' => RecordVersion::of(AttendancePolicy::where('site_id', $site)->get()), 'key' => 'p1'])
            ->assertSessionHas('feedback.type', 'success');
        $this->actingAs($admin)->get(route('att.policies'))->assertSee(__('att::att.ui.selfie_on'));
        $this->actingAs(F::viewer())->get(route('att.policies'))->assertOk()->assertDontSee('name="effective_from"', false);
    });
});

it('renders in English', function () {
    $admin = F::admin();
    $admin->forceFill(['locale' => 'en'])->save();

    foreach (['att.index', 'att.recap', 'att.corrections', 'att.corrections.create', 'att.import', 'att.policies'] as $name) {
        $this->actingAs($admin)->get(route($name))->assertOk()->assertDontSee('att::att.', false);
    }
});
