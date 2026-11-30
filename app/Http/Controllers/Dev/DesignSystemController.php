<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Pratinjau design system (hanya local). Semua data di sini adalah CONTOH,
 * bukan data nyata dan bukan seed.
 */
class DesignSystemController extends Controller
{
    public function components(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $sort = $request->query('sort');
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        $rows = $this->sampleRows()
            ->when($search !== '', fn (Collection $c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['name'].' '.$r['site']), mb_strtolower($search))))
            ->when($status !== '', fn (Collection $c) => $c->where('status', $status))
            ->when(in_array($sort, ['name', 'service', 'site'], true), fn (Collection $c) => $direction === 'desc' ? $c->sortByDesc($sort) : $c->sortBy($sort))
            ->values();

        $perPage = 5;
        $page = max(1, (int) $request->query('page', 1));
        $paginator = (new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page, ['path' => $request->url()]))
            ->appends($request->query());

        return view('dev.components', [
            'rows' => $paginator,
            'emptyRows' => new LengthAwarePaginator([], 0, $perPage, 1, ['path' => $request->url()]),
            'columns' => $this->columns(),
            'search' => $search,
            'status' => $status,
            'sort' => $sort,
            'direction' => $direction,
            'activeFilters' => $status !== '' ? 1 : 0,
            'donut' => $this->donut(),
            'lineLabels' => ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'],
            'lineValues' => [93.1, 94.0, 92.5, null, 95.2, 94.4, 91.8],
        ]);
    }

    public function management(): View
    {
        return view('dev.management', [
            'donut' => $this->donut(),
            'lineLabels' => ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'],
            'lineValues' => [93.1, 94.0, 92.5, 94.4, 95.2, 94.4, 91.8],
        ]);
    }

    public function employee(): View
    {
        return view('dev.employee');
    }

    public function career(): View
    {
        return view('dev.career');
    }

    /** @return list<array{key: string, label: string, sortable?: bool, render?: \Closure}> */
    private function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama', 'sortable' => true],
            ['key' => 'service', 'label' => 'Layanan', 'sortable' => true],
            ['key' => 'site', 'label' => 'Site', 'sortable' => true],
            ['key' => 'status', 'label' => 'Status', 'render' => fn ($row) => new HtmlString(
                view('components.ui.status-chip', ['status' => $row['status']])->render()
            )],
        ];
    }

    /** @return Collection<int, array<string, string|null>> */
    private function sampleRows(): Collection
    {
        return collect([
            ['name' => 'Contoh Satu', 'service' => 'Security', 'site' => 'Site Alfa', 'status' => 'approved'],
            ['name' => 'Contoh Dua', 'service' => 'Facility', 'site' => 'Site Bravo', 'status' => 'pending'],
            ['name' => 'Contoh Tiga', 'service' => 'Support', 'site' => 'Site Alfa', 'status' => 'new'],
            ['name' => 'Contoh Empat', 'service' => 'Agency', 'site' => null, 'status' => 'rejected'],
            ['name' => 'Contoh Lima', 'service' => 'Facility', 'site' => 'Site Charlie', 'status' => 'approved'],
            ['name' => 'Contoh Enam', 'service' => 'Security', 'site' => 'Site Bravo', 'status' => 'pending'],
            ['name' => 'Contoh Tujuh', 'service' => 'Support', 'site' => 'Site Charlie', 'status' => 'approved'],
            ['name' => 'Contoh Delapan', 'service' => 'Agency', 'site' => 'Site Alfa', 'status' => 'new'],
            ['name' => 'Contoh Sembilan', 'service' => 'Facility', 'site' => 'Site Bravo', 'status' => 'approved'],
            ['name' => 'Contoh Sepuluh', 'service' => 'Security', 'site' => 'Site Charlie', 'status' => 'rejected'],
            ['name' => 'Contoh Sebelas', 'service' => 'Support', 'site' => 'Site Alfa', 'status' => 'pending'],
            ['name' => 'Contoh Dua Belas', 'service' => 'Agency', 'site' => 'Site Bravo', 'status' => 'approved'],
        ]);
    }

    /** Distribusi tenaga kerja per kelompok layanan (nilai contoh). */
    private function donut(): array
    {
        return [
            ['label' => 'Facility', 'value' => 360],
            ['label' => 'Security', 'value' => 240],
            ['label' => 'Support', 'value' => 200],
            ['label' => 'Agency', 'value' => 160],
            ['label' => 'Internal', 'value' => 40],
        ];
    }
}
