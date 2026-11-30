<?php

namespace App\Modules\Contract\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contract\Models\Contract;
use App\Modules\Employee\Models\Employee;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Portal Employee: kontrak sendiri yang sudah dikirim. */
class MyContractController extends Controller
{
    use ServesContracts;

    public const VISIBLE = ['sent', 'signed', 'terminated'];

    public function index(Request $request)
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();

        return view('ctr::mine', ['rows' => $employee ? Contract::query()->where('employee_id', $employee->id)->whereIn('status', self::VISIBLE)->with('template')->orderByDesc('start_date')->get() : collect()]);
    }

    public function show(Request $request, Contract $contract)
    {
        $this->own($request, $contract, 'CTR.view');

        return view('ctr::mine_show', ['contract' => $contract, 'canDownload' => Gate::forUser($request->user())->allows('CTR.download', $contract)]);
    }

    public function download(Request $request, Contract $contract, string $format, AuditLogger $audit)
    {
        $this->own($request, $contract, 'CTR.download');

        return $this->document($request, $contract, $format, $audit);
    }

    private function own(Request $request, Contract $contract, string $permission): void
    {
        abort_if($contract->employee->user_id !== $request->user()->id || ! in_array($contract->getAttribute('status'), self::VISIBLE, true), 404);
        Gate::forUser($request->user())->authorize($permission, $contract);
    }
}
