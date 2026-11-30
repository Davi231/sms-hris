<?php

use App\Modules\Assignment\Models\Assignment;
use Illuminate\Support\Carbon;
use Tests\Support\AssignmentFixtures as A;
use Tests\Support\EmployeeFixtures;
use Tests\Support\OrgFixtures as O;

/*
| EMP-001 "cari/filter status, layanan dan site; data di luar scope tidak muncul". Site karyawan = penempatan yang BERJALAN hari ini (ASN).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 03:00:00');
    A::boot();
});

afterEach(fn () => Carbon::setTestNow());

/** @return list<string> nama karyawan pada hasil direktori */
function directoryNames(string $html): array
{
    preg_match_all('/Karyawan (Alfa|Beta|Gama|Delta)/', preg_replace('/<option[^>]*>.*?<\/option>/s', '', $html), $m);
    $names = array_values(array_unique($m[0]));
    sort($names);

    return $names;
}

it('filters the directory by the site where employees are placed today, and shows it', function () {
    $east = A::slot(site: ['name' => 'Site Timur']);
    $west = A::slot(site: ['name' => 'Site Barat']);
    $unused = A::slot(site: ['name' => 'Site Kosong']);
    A::place(A::employee(['full_name' => 'Karyawan Alfa']), $east);
    A::place(A::employee(['full_name' => 'Karyawan Beta']), $west);
    A::place(A::employee(['full_name' => 'Karyawan Gama']), $east, ['start_date' => A::day(10)]); // belum berjalan
    A::employee(['full_name' => 'Karyawan Delta']);
    $hr = EmployeeFixtures::hr();
    $page = fn (array $query = []) => $this->actingAs($hr)->get(route('emp.index', $query))->assertOk();

    $all = $page()->assertSee('Site Timur')->assertSee('Site Barat')->assertDontSee('Site Kosong');
    expect(directoryNames($all->getContent()))->toBe(['Karyawan Alfa', 'Karyawan Beta', 'Karyawan Delta', 'Karyawan Gama'])
        ->and(directoryNames($page(['site' => $east['site']->id])->getContent()))->toBe(['Karyawan Alfa'])
        ->and(directoryNames($page(['site' => $west['site']->id])->getContent()))->toBe(['Karyawan Beta']);
    $page(['site' => $unused['site']->id])->assertSee(__('common.ui.empty_no_results_title'));
    expect(Assignment::count())->toBe(3);
});

it('never offers or shows a site of an employee outside the viewer scope', function () {
    $mine = A::slot(site: ['name' => 'Site Saya']);
    $other = A::slot(site: ['name' => 'Site Orang Lain']);
    $own = A::employee(['full_name' => 'Karyawan Alfa']);
    A::place($own, $mine);
    A::place(A::employee(['full_name' => 'Karyawan Beta']), $other);
    $user = O::user(['EMP.view'], [['unit', $own->currentEmployment()->unit_id]]);

    $page = $this->actingAs($user)->get(route('emp.index'))->assertSee('Site Saya')->assertDontSee('Site Orang Lain');
    expect(directoryNames($page->getContent()))->toBe(['Karyawan Alfa']);
    $this->actingAs($user)->get(route('emp.index', ['site' => $other['site']->id]))->assertDontSee('Karyawan Beta')->assertSee(__('common.ui.empty_no_results_title'));
});
