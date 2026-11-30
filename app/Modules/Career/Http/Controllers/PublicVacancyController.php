<?php

namespace App\Modules\Career\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Recruitment\VacancyBoard;
use Illuminate\Http\Request;

/** CAR-001: lowongan publik. Hanya yang terbuka dan hanya kolom publik. */
class PublicVacancyController extends Controller
{
    public function index(Request $request, VacancyBoard $board)
    {
        $text = fn (string $key) => is_string($request->query($key)) ? mb_substr(trim($request->query($key)), 0, 100) : '';
        $filters = ['q' => $text('q'), 'position' => (int) $text('position'), 'location' => $text('location'), 'service' => $text('service')];
        $all = $board->open();

        return view('car::public.jobs', [
            'filters' => $filters, 'jobs' => $board->open($filters),
            'positions' => $all->pluck('position', 'position_id')->sort(), 'locations' => $all->pluck('location')->unique()->sort()->values(), 'services' => $all->pluck('service')->unique()->sort()->values(),
        ]);
    }

    public function show(int $vacancy, VacancyBoard $board)
    {
        return view('car::public.job', ['job' => $board->find($vacancy) ?? abort(404)]);
    }
}
