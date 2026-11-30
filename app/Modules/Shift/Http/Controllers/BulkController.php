<?php

namespace App\Modules\Shift\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assignment\PositionNames;
use App\Modules\Employee\Models\Employee;
use App\Modules\Organization\OrgGraph;
use App\Modules\Project\Models\Project;
use App\Modules\Shift\Actions\ApplyShiftBulk;
use App\Modules\Shift\BulkPlanner;
use App\Modules\Shift\Models\ShiftPattern;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftScope;
use App\Modules\Site\Models\Site;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Time\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** SHF-003/005: formulir jadwal massal (preview lewat GET, simpan lewat POST). */
class BulkController extends Controller
{
    use RespondsWithFeedback;

    private const SPEC = ['from', 'to', 'mode', 'template_id', 'pattern_id', 'offset', 'weekdays', 'holidays', 'overwrite', 'site_id', 'project_id', 'position_id', 'unit_id', 'employee_numbers'];

    public function __construct(private readonly ShiftScope $scope) {}

    public function form(Request $request, BulkPlanner $planner, PositionNames $positions, OrgGraph $graph)
    {
        $user = $request->user();
        $planner->authorize($user);
        $input = $request->only(self::SPEC) + ['from' => BusinessDate::today(), 'to' => BusinessDate::now()->addDays(6)->toDateString(), 'mode' => 'shift', 'weekdays' => range(1, 7), 'holidays' => 1];
        $plan = null;
        $problem = null;

        if ($request->boolean('preview')) {
            try {
                $plan = $planner->plan($user, $this->spec($request, $input));
            } catch (ValidationException $e) {
                $problem = collect($e->errors())->flatten()->first();
            }
        }

        $visible = fn () => $this->scope->placements($user, ShiftAccess::WRITE)->whereDate('assignments.end_date', '>=', BusinessDate::now()->subDays(31)->toDateString());
        $masters = fn ($query) => $this->scope->masters($query->where('status', 'active'), $user, ShiftAccess::WRITE)->orderBy('code')->get();

        return view('shf::bulk', [
            'input' => $input, 'plan' => $plan, 'problem' => $problem, 'spec' => $request->only(self::SPEC),
            'templates' => $masters(ShiftTemplate::query()), 'patterns' => $masters(ShiftPattern::query()),
            'siteFilter' => Site::query()->whereIn('id', $visible()->select('assignments.site_id'))->orderBy('name')->pluck('name', 'id'),
            'projectFilter' => Project::query()->whereIn('id', $visible()->select('assignments.project_id'))->orderBy('name')->pluck('name', 'id'),
            'positionFilter' => $positions->for($visible()->distinct()->pluck('assignments.position_id')->all()),
            'unitFilter' => $graph->unitsOn(BusinessDate::now())->filter(fn ($v) => $v->is_active)->sortBy('name')->mapWithKeys(fn ($v, $id) => [$id => $v->name]),
        ]);
    }

    public function apply(Request $request, ApplyShiftBulk $apply): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:100']]);
        $version = $this->expectedVersion($request);
        $spec = $this->spec($request, $request->only(self::SPEC));

        return $this->act(fn () => $apply->handle($request->user(), $spec, $data['key'], $version), 'shf::shf.ui.bulk_ok', route('shf.index', ['from' => $spec['from'] ?? null]));
    }

    /**
     * Isian formulir menjadi spesifikasi rencana. Nomor karyawan dibatasi pada penempatan dalam akses; nomor di luar akses = tidak dikenal.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function spec(Request $request, array $input): array
    {
        $numbers = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) ($input['employee_numbers'] ?? '')) ?: [])));
        $ids = [];

        if ($numbers !== []) {
            $ids = Employee::query()->whereIn('employee_number', $numbers)->whereIn('id', $this->scope->placements($request->user(), ShiftAccess::WRITE)->select('assignments.employee_id'))->pluck('id')->all();

            if (count($ids) !== count(array_unique($numbers))) {
                throw ValidationException::withMessages(['employee_numbers' => __('shf::shf.errors.group_unknown')]);
            }
        }

        unset($input['employee_numbers']);

        return ['holidays' => (bool) ($input['holidays'] ?? false), 'overwrite' => (bool) ($input['overwrite'] ?? false), 'employee_ids' => $ids] + $input;
    }
}
