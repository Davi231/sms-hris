<?php

use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\LeaveFixtures as L;
use Tests\Support\Rbac;
use Tests\Support\ShiftFixtures as S;

/*
| Beranda portal Employee dan kerangka mobile-nya (CLAUDE.md "UI dan design system", acuan docs/design/employee-mobile.png): sapaan, kartu
| kehadiran, Menu Utama sesuai PRD J, Jadwal Kerja, dan menu bawah empat item. Data belum tersedia tidak ditulis sebagai nol.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00'); // Senin 07.30 WIB
    L::boot();
    $this->me = L::worker(AssignmentFixtures::slot([], ['name' => 'Site Alfa']));
    $this->me['employee']->update(['full_name' => 'Rizki Saputra Contoh']);
});

afterEach(fn () => Carbon::setTestNow());

function wib(string $local): void
{
    Carbon::setTestNow(Carbon::parse($local, 'Asia/Jakarta')->utc());
}

it('greets by first name with initials and the service group and site of the current placement', function () {
    $this->actingAs($this->me['user'])->get(route('employee.home'))->assertOk()
        ->assertSee(__('common.home.greeting', ['name' => 'Rizki']))->assertSee('Facility · Site Alfa')->assertSee('>RS<', false);
});

it('shows this month attendance from published shifts, leaving out leave and a shift not yet over', function () {
    foreach (range(0, 4) as $day) {
        S::published($this->me['placement'], $day);
    }

    $type = L::type();
    L::balance($this->me, $type, 5);
    L::decide(L::request($this->me, $type, 3, 3));

    foreach (['2026-11-02', '2026-11-04'] as $date) {
        wib($date.' 07:35');
        A::clock($this->me);
        wib($date.' 16:05');
        A::clock($this->me, 'out');
    }

    wib('2026-11-06 07:00'); // shift hari ini belum selesai dan belum clock in: belum dihitung

    $this->actingAs($this->me['user'])->get(route('employee.home'))->assertSee(__('common.home.month_title'))->assertSee(__('common.home.work_days', ['count' => 2]))
        ->assertSee(__('common.home.ratio', ['present' => 2, 'scheduled' => 3]))->assertSee('67%')->assertSee(__('common.home.today_shift', ['time' => '08.00–16.00']));
});

it('says the rate is not available instead of zero when nothing is scheduled', function () {
    $this->actingAs($this->me['user'])->get(route('employee.home'))->assertSee(__('common.home.work_days', ['count' => 0]))->assertSee(__('common.home.no_rate'))
        ->assertSee(__('common.home.no_schedule_today'))->assertDontSee('0%');
});

it('offers clock in, then clock out, as the accent action', function () {
    S::published($this->me['placement'], 0);
    $user = $this->me['user'];

    $this->actingAs($user)->get(route('employee.home'))->assertSee('data-clock-action="in"', false)->assertSee(__('att::att.ui.clock_in'))->assertSee(route('att.mine'), false);
    A::clock($this->me);
    $this->actingAs($user)->get(route('employee.home'))->assertSee('data-clock-action="out"', false)->assertSee(__('att::att.ui.clock_out'));
});

it('lists the eight main menu tiles in PRD order, the first one highlighted', function () {
    $html = $this->actingAs($this->me['user'])->get(route('employee.home'))->getContent();

    preg_match_all('/data-tile="([a-z_]+)"/', $html, $found);
    expect($found[1])->toBe(['attendance', 'schedule', 'work_report', 'requests', 'kpi', 'payroll_tax', 'contracts', 'helpdesk'])
        ->and($html)->toMatch('/data-tile="attendance"[^>]*data-highlight/')->and($html)->toContain('href="'.route('shf.mine').'"');
});

it('shows the next published shift with date, name, time and site', function () {
    $this->actingAs($this->me['user'])->get(route('employee.home'))->assertSee(__('common.home.schedule_title'))->assertSee(__('common.home.no_next_shift'));

    S::published($this->me['placement'], 1, S::template(['name' => 'Shift Pagi Contoh']));
    $this->actingAs($this->me['user'])->get(route('employee.home'))->assertSee('Shift Pagi Contoh')->assertSee('Site Alfa')->assertSee('08.00–16.00')->assertSee('data-date-block', false)
        ->assertSee('href="'.route('shf.mine').'"', false)->assertDontSee(__('common.home.no_next_shift'));
});

it('explains an unlinked account, and hides cards without the permission', function () {
    $unlinked = A::portalUser();
    $this->actingAs($unlinked)->get(route('employee.home'))->assertOk()->assertSee(__('common.home.unlinked_title'))->assertDontSee(__('common.home.month_title'));

    $bare = User::factory()->create(['name' => 'Tanpa Hak']);
    Rbac::grant($bare, Rbac::role('bare-'.$bare->id, ['PORTAL.employee']), [['own']]);
    $this->actingAs($bare)->get(route('employee.home'))->assertOk()->assertDontSee(__('common.home.month_title'))->assertDontSee(__('common.home.schedule_title'));
});

it('is framed as a phone app with a four item bottom menu that marks the current page', function () {
    $user = $this->me['user'];
    $home = $this->actingAs($user)->get(route('employee.home'))->getContent();
    $leave = $this->actingAs($user)->get(route('lev.mine'))->getContent();

    foreach ([$home, $leave] as $html) {
        expect($html)->toContain('max-w-[430px]')->toContain('md:bg-navy')->toContain('viewport-fit=cover')->toContain('phone-app')->toContain('href="'.route('employee.home').'"');
        preg_match_all('/data-bottom-item="([a-z]+)"/', $html, $found);
        expect($found[1])->toBe(['home', 'activity', 'inbox', 'profile']);
    }

    expect($home)->toMatch('/data-bottom-item="home"[^>]*aria-current="page"/')->and($leave)->not->toMatch('/data-bottom-item="home"[^>]*aria-current="page"/')
        ->and($this->actingAs($user)->get(route('profile.edit'))->getContent())->toMatch('/data-bottom-item="profile"[^>]*aria-current="page"/');
});
