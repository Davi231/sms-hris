<?php

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/*
| Komponen baku di resources/views/components/ui. Setiap komponen diuji pada
| state-nya: default, disabled, error, loading, dan teks dua bahasa.
| Fokus terlihat dijamin tema (app.css :focus-visible) dan diperiksa di browser.
*/

function html(string $template, array $data = []): string
{
    return (string) test()->blade($template, $data);
}

function paginatorOf(int $total, int $perPage = 5, int $page = 1): LengthAwarePaginator
{
    $items = collect(range(1, $total))->map(fn ($i) => ['name' => "Baris {$i}", 'status' => null])->forPage($page, $perPage)->values();

    return new LengthAwarePaginator($items, $total, $perPage, $page, ['path' => '/tabel']);
}

describe('button', function () {
    it('renders the four variants with accessible contrast pairs', function () {
        expect(html('<x-ui.button>A</x-ui.button>'))->toContain('bg-royal', 'text-white');
        expect(html('<x-ui.button variant="accent">A</x-ui.button>'))->toContain('bg-accent', 'text-navy')->not->toContain('text-white');
        expect(html('<x-ui.button variant="secondary">A</x-ui.button>'))->toContain('bg-light', 'text-royal');
        expect(html('<x-ui.button variant="danger">A</x-ui.button>'))->toContain('bg-danger', 'text-white');
    });

    it('can show an icon and an arrow', function () {
        expect(html('<x-ui.button icon="plus" :arrow="true">A</x-ui.button>'))->toContain('<svg')->and(substr_count(html('<x-ui.button icon="plus" :arrow="true">A</x-ui.button>'), '<svg'))->toBe(2);
    });

    it('is a real disabled button', function () {
        expect(html('<x-ui.button :disabled="true">A</x-ui.button>'))->toContain('disabled')->toContain('cursor-not-allowed');
    });

    it('shows loading as busy, disabled, with spinner text', function () {
        $out = html('<x-ui.button :loading="true">Simpan</x-ui.button>');

        expect($out)->toContain('aria-busy="true"', 'disabled', 'animate-spin', 'Memuat');
    });

    it('renders a link, but never a clickable link when disabled', function () {
        expect(html('<x-ui.button href="/x">A</x-ui.button>'))->toContain('<a ', 'href="/x"');
        expect(html('<x-ui.button href="/x" :disabled="true">A</x-ui.button>'))->not->toContain('<a ')->toContain('<button');
    });

    it('keeps a 44px touch target', function () {
        expect(html('<x-ui.button>A</x-ui.button>'))->toContain('min-h-11');
        expect(html('<x-ui.button size="sm">A</x-ui.button>'))->toContain('min-h-11');
    });
});

describe('form controls', function () {
    it('links label, hint and error to the input', function () {
        $out = html('<x-ui.input name="email" label="Email" hint="Email kantor" error="Format salah" :required="true" />');

        expect($out)->toContain('for="email"', 'id="email"', 'aria-invalid="true"', 'aria-describedby="email-hint email-error"')
            ->toContain('Format salah', 'border-danger', 'required')
            ->toContain('wajib diisi');
    });

    it('has a clean default state', function () {
        $out = html('<x-ui.input name="nama" label="Nama" />');

        expect($out)->not->toContain('aria-invalid')->not->toContain('aria-describedby')->toContain('border-field', 'min-h-11');
    });

    it('supports disabled and loading', function () {
        expect(html('<x-ui.input name="a" label="A" :disabled="true" />'))->toContain('disabled');
        expect(html('<x-ui.input name="a" label="A" :loading="true" />'))->toContain('aria-busy="true"', 'animate-spin');
    });

    it('adds an accessible show/hide toggle to password inputs', function () {
        $out = html('<x-ui.input name="password" type="password" label="Password" />');

        expect($out)->toContain('aria-pressed', 'Tampilkan password', 'Sembunyikan password', 'min-w-11');
    });

    it('reads the error from the validation error bag', function () {
        $bag = (new ViewErrorBag)->put('default', new MessageBag(['email' => ['Email wajib diisi.']]));

        // ShareErrorsFromSession membagikan $errors ke semua view, termasuk komponen.
        view()->share('errors', $bag);

        expect(html('<x-ui.input name="email" label="Email" />'))->toContain('Email wajib diisi.', 'aria-invalid="true"');
    });

    it('renders select with placeholder, error, disabled', function () {
        $out = html('<x-ui.select name="s" label="Layanan" placeholder="Pilih" error="Wajib dipilih"><option>A</option></x-ui.select>');

        expect($out)->toContain('<option value="">Pilih</option>', 'aria-invalid="true"', 'Wajib dipilih');
        expect(html('<x-ui.select name="s" label="L" :disabled="true"><option>A</option></x-ui.select>'))->toContain('disabled');
    });

    it('makes the whole checkbox/radio row the label (>= 44px target)', function () {
        $out = html('<x-ui.checkbox name="ok" label="Setuju" />');

        expect($out)->toContain('type="checkbox"', 'for="ok"', 'min-h-11')->and($out)->toMatch('/<label[^>]*>\s*<input/');
        expect(html('<x-ui.radio name="g" value="a" label="A" />'))->toContain('type="radio"', 'id="g-a"');
    });

    it('shows checkbox error and disabled', function () {
        expect(html('<x-ui.checkbox name="ok" label="Setuju" error="Wajib" />'))->toContain('aria-invalid="true"', 'border-danger');
        expect(html('<x-ui.checkbox name="ok" label="Setuju" :disabled="true" />'))->toContain('disabled');
    });

    it('renders the toggle as a switch', function () {
        $out = html('<x-ui.toggle name="aktif" label="Aktif" :checked="true" />');

        expect($out)->toContain('role="switch"', 'checked', 'peer-checked:bg-bright');
        expect(html('<x-ui.toggle name="aktif" label="Aktif" :disabled="true" />'))->toContain('disabled');
    });
});

describe('display components', function () {
    it('renders stat-card with a trend that is not color-only', function () {
        $out = html('<x-ui.stat-card label="Karyawan" value="1.234" trend="5%" direction="up" icon="users" />');

        expect($out)->toContain('1.234', '5%', 'naik', 'text-approved');
    });

    it('shows "belum tersedia" for a missing value, never zero', function () {
        $out = html('<x-ui.stat-card label="KPI" :value="null" trend="5%" direction="up" />');

        expect($out)->toContain('Belum tersedia')->not->toContain('naik')->not->toContain('>0<');
    });

    it('renders status chips with text and icon for each status', function (string $status, string $label) {
        $out = html('<x-ui.status-chip status="'.$status.'" />');

        expect($out)->toContain($label, '<svg');
    })->with([['pending', 'Menunggu'], ['approved', 'Disetujui'], ['new', 'Baru'], ['rejected', 'Ditolak']]);

    it('renders chips in English', function () {
        app()->setLocale('en');

        expect(html('<x-ui.status-chip status="approved" />'))->toContain('Approved');
    });

    it('renders progress with aria values, clamping out-of-range', function () {
        expect(html('<x-ui.progress label="Dokumen" :value="75" />'))->toContain('role="progressbar"', 'aria-valuenow="75"', '75%');
        expect(html('<x-ui.progress label="Dokumen" :value="150" />'))->toContain('aria-valuenow="100"');
        expect(html('<x-ui.progress label="Dokumen" :value="null" />'))->toContain('Belum tersedia')->not->toContain('aria-valuenow');
    });

    it('renders alerts with reference or transaction id', function () {
        expect(html('<x-ui.alert title="Gagal" reference="REF-1">Coba lagi</x-ui.alert>'))->toContain('role="alert"', 'ID referensi: REF-1');
        expect(html('<x-ui.alert variant="success" reference="TRX-9">Ok</x-ui.alert>'))->toContain('role="status"', 'ID transaksi: TRX-9');
    });

    it('distinguishes "no data yet" from "filter without results"', function () {
        expect(html('<x-ui.empty-state variant="no-data" />'))->toContain('Belum ada data');
        expect(html('<x-ui.empty-state variant="no-results" />'))->toContain('Tidak ada hasil')->not->toContain('Belum ada data');
    });

    it('renders page-header with breadcrumb and current page', function () {
        $out = html('<x-ui.page-header title="Karyawan" :breadcrumbs="[[\'label\' => \'Beranda\', \'href\' => \'/\'], [\'label\' => \'Karyawan\']]" />');

        expect($out)->toContain('<h1', 'aria-label="Jejak halaman"', 'href="/"', 'aria-current="page"');
    });

    it('renders card as a link only with href', function () {
        expect(html('<x-ui.card>x</x-ui.card>'))->not->toContain('<a ')->toContain('rounded-card', 'shadow-soft');
        expect(html('<x-ui.card href="/x">x</x-ui.card>'))->toContain('<a ', 'href="/x"');
    });

    it('renders feature-tile as link or disabled', function () {
        expect(html('<x-ui.feature-tile label="Absensi" icon="map-pin" href="/a" />'))->toContain('<a', 'href="/a"', 'min-h-24');
        expect(html('<x-ui.feature-tile label="Absensi" icon="map-pin" />'))->toContain('aria-disabled="true"')->not->toContain('<a')->not->toContain('href=');
    });

    it('renders the attendance ring with a textual value', function () {
        expect(html('<x-ui.attendance-ring :value="94" label="Kehadiran" />'))->toContain('aria-label="Kehadiran: 94%"', '94%');
        expect(html('<x-ui.attendance-ring :value="null" label="Kehadiran" />'))->toContain('Belum tersedia')->not->toContain('stroke-accent');
    });
});

describe('data-table', function () {
    $columns = [['key' => 'name', 'label' => 'Nama', 'sortable' => true], ['key' => 'status', 'label' => 'Status']];

    it('renders rows, count, search and sortable headers', function () use ($columns) {
        $out = html('<x-ui.data-table caption="Karyawan" :columns="$c" :rows="$r" />', ['c' => $columns, 'r' => paginatorOf(12)]);

        expect($out)->toContain('Baris 1', 'Menampilkan 1–5 dari 12 hasil', 'role="search"', 'aria-sort="none"', 'Halaman 1 dari 3', 'Berikutnya')
            ->toContain('scope="col"');
    });

    it('marks null cells as unavailable, not blank or zero', function () use ($columns) {
        expect(html('<x-ui.data-table caption="K" :columns="$c" :rows="$r" />', ['c' => $columns, 'r' => paginatorOf(2)]))->toContain('Belum tersedia');
    });

    it('shows sort direction and keeps it in links', function () use ($columns) {
        $out = html('<x-ui.data-table caption="K" :columns="$c" :rows="$r" sort="name" direction="asc" />', ['c' => $columns, 'r' => paginatorOf(2)]);

        expect($out)->toContain('aria-sort="ascending"', 'direction=desc');
    });

    it('offers reset only when filtered, and tells the two empty cases apart', function () use ($columns) {
        $empty = paginatorOf(0);
        $none = html('<x-ui.data-table caption="K" :columns="$c" :rows="$r" />', ['c' => $columns, 'r' => $empty]);
        $filtered = html('<x-ui.data-table caption="K" :columns="$c" :rows="$r" search="zzz" />', ['c' => $columns, 'r' => $empty]);

        expect($none)->toContain('Belum ada data', '0 hasil')->not->toContain('Reset filter');
        expect($filtered)->toContain('Tidak ada hasil', 'Reset filter')->not->toContain('Belum ada data');
        expect(html('<x-ui.data-table caption="K" :columns="$c" :rows="$r" :active-filters="1" />', ['c' => $columns, 'r' => $empty]))->toContain('Tidak ada hasil');
    });

    it('renders loading and error states', function () use ($columns) {
        $loading = html('<x-ui.data-table caption="K" :columns="$c" :rows="$r" :loading="true" />', ['c' => $columns, 'r' => paginatorOf(0)]);
        $error = html('<x-ui.data-table caption="K" :columns="$c" :rows="$r" error="Gagal memuat" error-reference="REF-1" />', ['c' => $columns, 'r' => paginatorOf(0)]);

        expect($loading)->toContain('aria-busy="true"', 'animate-pulse', 'Memuat');
        expect($error)->toContain('Gagal memuat', 'ID referensi: REF-1', 'role="alert"');
    });

    it('lets the scroll region be reached by keyboard', function () use ($columns) {
        expect(html('<x-ui.data-table caption="K" :columns="$c" :rows="$r" />', ['c' => $columns, 'r' => paginatorOf(2)]))->toContain('role="region" tabindex="0"');
    });

    it('translates to English', function () use ($columns) {
        app()->setLocale('en');
        $out = html('<x-ui.data-table caption="Staff" :columns="$c" :rows="$r" />', ['c' => $columns, 'r' => paginatorOf(12)]);

        expect($out)->toContain('Showing 1–5 of 12 results', 'Page 1 of 3', 'Next', 'Not available yet');
    });
});

describe('modal-confirm', function () {
    it('shows object, impact and a required reason', function () {
        $out = html('<x-ui.modal-confirm id="m1" name="Template PKWT v2" impact="Template dinonaktifkan." title="Nonaktifkan?" confirm-label="Nonaktifkan"><x-slot:trigger><button>Buka</button></x-slot:trigger></x-ui.modal-confirm>');

        expect($out)->toContain('<dialog', 'aria-labelledby="m1-title"', 'aria-describedby="m1-impact"', 'Template PKWT v2', 'Template dinonaktifkan.', 'name="reason"', 'required', 'minlength="5"', 'bg-danger')
            ->toContain('Batal', 'autofocus', 'Buka');
    });

    it('omits the reason field when not required (publish, payment)', function () {
        $out = html('<x-ui.modal-confirm id="m2" name="Batch" impact="Terbit." title="Terbitkan?" confirm-label="Terbitkan" variant="primary" :reason="false"><x-slot:trigger><button>Buka</button></x-slot:trigger></x-ui.modal-confirm>');

        expect($out)->not->toContain('name="reason"')->toContain('bg-royal');
    });
});

describe('charts', function () {
    it('renders the donut with a textual legend', function () {
        $out = html('<x-ui.chart-donut title="Distribusi" :segments="$s" />', ['s' => [['label' => 'Facility', 'value' => 75], ['label' => 'Security', 'value' => 25]]]);

        expect($out)->toContain('<canvas', 'aria-label="Distribusi"', 'Facility', '75%', '25%', 'chartDonut', 'bg-royal');
    });

    it('shows unavailable instead of an empty chart', function () {
        expect(html('<x-ui.chart-donut title="X" :segments="[]" />'))->toContain('Belum tersedia')->not->toContain('<canvas');
        expect(html('<x-ui.chart-line title="X" :labels="[\'a\']" :values="[null]" />'))->toContain('Belum tersedia')->not->toContain('<canvas');
    });

    it('keeps missing line values as gaps and exposes a data table', function () {
        $out = html('<x-ui.chart-line title="Kehadiran" :labels="[\'Sen\', \'Sel\']" :values="[93.1, null]" />');

        expect($out)->toContain('<canvas', 'chartLine', '93.1%', 'Belum tersedia')->toContain('null');
    });
});

describe('English', function () {
    it('translates shared ui strings', function () {
        app()->setLocale('en');

        expect(html('<x-ui.empty-state variant="no-results" />'))->toContain('No results');
        expect(html('<x-ui.stat-card label="KPI" :value="null" />'))->toContain('Not available yet');
        expect(html('<x-ui.button :loading="true">Save</x-ui.button>'))->toContain('Loading');
    });
});
