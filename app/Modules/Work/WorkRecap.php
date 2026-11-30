<?php

namespace App\Modules\Work;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Form\Models\FormField;
use App\Modules\Shift\ShiftRules;
use App\Modules\Work\Models\WorkReport;
use App\Support\Export\Csv;
use App\Support\Scope\EmployeeRecordScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** WRK-005: daftar dan rekap menurut filter dan scope; dipakai halaman dan ekspor CSV. */
class WorkRecap
{
    public const MAX_ROWS = 2000;

    public function __construct(private readonly EmployeeRecordScope $scope) {}

    /**
     * @param  array<string, mixed>  $input  site, template, status, search, from, to
     * @return array{site: int, template: int, status: string, search: string, from: ?string, to: ?string}
     */
    public function filters(array $input): array
    {
        $date = function (string $key) use ($input): ?string {
            try {
                return empty($input[$key]) ? null : ShiftRules::date($input[$key], $key);
            } catch (ValidationException) {
                return null;
            }
        };

        return ['site' => (int) ($input['site'] ?? 0), 'template' => (int) ($input['template'] ?? 0),
            'status' => in_array($input['status'] ?? '', WorkReport::STATUSES, true) ? $input['status'] : '',
            'search' => is_string($input['search'] ?? null) ? trim($input['search']) : '', 'from' => $date('from'), 'to' => $date('to')];
    }

    /** @param array<string, mixed> $filters @param list<string> $permissions */
    public function query(User $user, array $filters, array $permissions, bool $withStatus = true): Builder
    {
        $like = '%'.addcslashes($filters['search'], '%_\\').'%';

        return $this->scope->requests(WorkReport::query(), $user, $permissions)
            ->when($filters['site'] > 0, fn ($q) => $q->where('site_id', $filters['site']))
            ->when($filters['template'] > 0, fn ($q) => $q->where('template_id', $filters['template']))
            ->when($withStatus && $filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['from'] !== null, fn ($q) => $q->whereDate('work_date', '>=', $filters['from']))
            ->when($filters['to'] !== null, fn ($q) => $q->whereDate('work_date', '<=', $filters['to']))
            ->when($filters['search'] !== '', fn ($q) => $q->whereIn('employee_id', Employee::query()->where('full_name', 'like', $like)->orWhere('employee_number', 'like', $like)->select('id')));
    }

    /** @param array<string, mixed> $filters @return list<list<mixed>> baris pertama = nama kolom */
    public function lines(User $user, array $filters): array
    {
        $query = $this->query($user, $filters, ['WRK.export']);

        if ((clone $query)->count() > self::MAX_ROWS) {
            WorkRules::fail('from', 'too_many', ['max' => self::MAX_ROWS]);
        }

        $rows = $query->with(['employee', 'site', 'template', 'templateVersion.fields'])->orderBy('work_date')->orderBy('id')->get();
        $lines = $rows->map(function (WorkReport $r) {
            $version = $r->current();
            $counts = $version->photos->countBy('field_key');
            $answers = $r->templateVersion->fields->map(fn (FormField $f) => $f->label.': '.AnswerText::of($f, $version->answers[$f->key] ?? null, $counts->get($f->key, 0)))->implode('; ');

            return array_map([Csv::class, 'cell'], [$r->number(), $r->work_date->toDateString(), $r->employee->employee_number, $r->employee->full_name, $r->site->name,
                $r->template->code, $r->templateVersion->version, $r->getAttribute('status'), $r->revision, $r->submitted_at?->toDateTimeString(), $answers]);
        })->all();

        return [['number', 'work_date', 'employee_number', 'name', 'site', 'template', 'template_version', 'status', 'revision', 'submitted_at', 'answers'], ...$lines];
    }
}
