<?php

namespace App\Modules\Performance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Employee\Models\Employee;
use App\Modules\Performance\Models\PerformanceReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * UI-PER-01 portal Employee (UAT-PER): hanya milik sendiri dan hanya revisi yang TERBIT. Catatan privat, bukti, dan catatan perhitungan KPI
 * tidak dikirim ke tampilan.
 */
class MyReviewController extends Controller
{
    /** Kolom baris KPI yang boleh dilihat karyawan. */
    private const LINE_KEYS = ['name', 'unit', 'weight', 'target', 'actual', 'score'];

    public function index(Request $request)
    {
        $employee = Employee::query()->where('user_id', $request->user()->getKey())->first();
        $reviews = $employee ? PerformanceReview::query()->where('employee_id', $employee->id)->whereNotNull('published_revision')->orderByDesc('period')->limit(24)->get() : collect();

        return view('per::mine', ['employee' => $employee, 'rows' => $reviews->map(fn (PerformanceReview $r) => ['review' => $r, 'version' => $r->publishedVersion()])]);
    }

    public function show(Request $request, PerformanceReview $review)
    {
        $user = $request->user();
        abort_if($review->employee->user_id !== $user->getKey() || $review->published_revision === null, 404);
        Gate::forUser($user)->authorize('PER.view', $review);
        $version = $review->publishedVersion();

        return view('per::mine_show', [
            'review' => $review,
            'result' => [
                'kpi_total' => $version->kpi_total, 'manual_score' => $version->manual_score, 'manual_reason' => $version->manual_reason, 'feedback' => $version->feedback,
                'improvement_plan' => $version->improvement_plan, 'published_at' => $version->published_at,
                'lines' => array_map(fn (array $line) => array_intersect_key($line, array_flip(self::LINE_KEYS)) + ['adjusted' => $line['override'] !== null], $version->kpi_lines),
            ],
        ]);
    }
}
