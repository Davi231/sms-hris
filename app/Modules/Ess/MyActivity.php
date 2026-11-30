<?php

namespace App\Modules\Ess;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceCorrection;
use App\Modules\Employee\Models\Employee;
use App\Modules\Employee\Models\EmployeeChange;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Overtime\Models\OvertimeRequest;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Modules\Work\Models\WorkReport;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * ESS-002: laporan, pengajuan, dan tiket milik sendiri. Dibaca langsung dari modul sumber (tidak ada salinan); status mengikuti modul itu.
 * Bagian tanpa izin tidak disiapkan sama sekali.
 */
class MyActivity
{
    private const LIMIT = 5;

    /** Halaman milik sendiri tanpa daftar status di sini. @return list<array{key: string, href: string, icon: string}> */
    public function links(User $user): array
    {
        $own = new SimulatedResource(['owner_user_id' => $user->getKey()]);
        $links = [['documents', 'ESS.view', 'ess.documents', 'folder-open'], ['asset', 'AST.view', 'ast.mine', 'archive-box'], ['training', 'TRN.view', 'trn.mine', 'academic-cap'], ['offboarding', 'OFF.view', 'off.mine', 'arrow-right-start-on-rectangle']];

        return collect($links)->filter(fn (array $l) => Route::has($l[2]) && Gate::forUser($user)->allows($l[1], $own))->map(fn (array $l) => ['key' => $l[0], 'href' => route($l[2]), 'icon' => $l[3]])->values()->all();
    }

    /** @return list<array{key: string, href: ?string, items: list<array{title: string, date: mixed, partial: string, data: array<string, mixed>, href: ?string}>}> */
    public function sections(User $user, Employee $employee): array
    {
        $own = new SimulatedResource(['owner_user_id' => $user->getKey()]);
        $item = fn (string $title, mixed $date, string $partial, string $status, ?string $href, string $variable = 'status') => compact('title', 'date', 'partial', 'href') + ['data' => [$variable => $status]];
        $mine = fn (string $model) => $model::query()->where('employee_id', $employee->id)->orderByDesc('id')->limit(self::LIMIT);

        $sections = [
            ['work', 'WRK.view', 'wrk.mine', fn () => $mine(WorkReport::class)->with('templateVersion.template')->get()
                ->map(fn (WorkReport $r) => $item($r->templateVersion?->template?->name ?? __('ess::ess.section.work'), $r->work_date, 'wrk::status', $r->getAttribute('status'), route('wrk.mine.show', $r)))],
            ['leave', 'LEV.view', 'lev.mine', fn () => $mine(LeaveRequest::class)->with('type')->get()
                ->map(fn (LeaveRequest $r) => $item($r->type->name, $r->start_date, 'lev::status', $r->getAttribute('status'), route('lev.mine')))],
            ['overtime', 'OVT.view', 'ovt.mine', fn () => $mine(OvertimeRequest::class)->get()
                ->map(fn (OvertimeRequest $r) => $item(__('ess::ess.section.overtime'), $r->work_date, 'ovt::status', $r->getAttribute('status'), route('ovt.mine')))],
            ['correction', 'ATT.view', 'att.mine', fn () => $mine(AttendanceCorrection::class)->get()
                ->map(fn (AttendanceCorrection $r) => $item($r->number(), $r->work_date, 'att::state', $r->getAttribute('status'), route('att.mine'), 'state'))],
            ['change', 'EMP.view', 'emp.me', fn () => $mine(EmployeeChange::class)->get()
                ->map(fn (EmployeeChange $r) => $item(__('ess::ess.section.change'), $r->created_at, 'emp::status', $r->getAttribute('status'), route('emp.me')))],
            ['claim', 'REI.view', 'rei.mine', fn () => $mine(ReimbursementClaim::class)->with('category')->get()
                ->map(fn (ReimbursementClaim $r) => $item($r->category->name, $r->expense_date, 'rei::status', $r->getAttribute('status'), route('rei.mine.show', $r)))],
            ['ticket', 'HLP.view', 'hlp.mine', fn () => $mine(Ticket::class)->get()
                ->map(fn (Ticket $r) => $item($r->subject, $r->created_at, 'hlp::status', $r->status, route('hlp.mine.show', $r)))],
        ];

        $result = [];

        foreach ($sections as [$key, $permission, $route, $items]) {
            if (Gate::forUser($user)->allows($permission, $own)) {
                $result[] = ['key' => $key, 'href' => Route::has($route) ? route($route) : null, 'items' => $items()->values()->all()];
            }
        }

        return $result;
    }
}
