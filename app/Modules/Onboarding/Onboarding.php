<?php

namespace App\Modules\Onboarding;

use App\Models\User;
use App\Modules\Contract\ContractReader;
use App\Modules\Employee\Models\Employee;
use App\Modules\Onboarding\Models\OnboardingCase;
use App\Modules\Onboarding\Models\OnboardingItem;
use App\Modules\Onboarding\Models\Requirement;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Pembuatan proses, pemenuhan persyaratan, dan batas daftar menurut unit. */
class Onboarding
{
    public function __construct(private readonly ContractReader $contracts, private readonly AccessEvaluator $evaluator) {}

    /** Satu proses berjalan per karyawan dan per asal lamaran; bila sudah ada, itu yang dikembalikan (ONB-001 tanpa duplikasi). Dipanggil di dalam transaksi. */
    public function open(Employee $employee, string $startDate, ?int $serviceTypeId, ?int $applicationId, ?int $actorId): OnboardingCase
    {
        $existing = OnboardingCase::query()->where(fn ($q) => $q->where('active_key', (string) $employee->id)->when($applicationId, fn ($w) => $w->orWhere('application_id', $applicationId)))->first();

        if ($existing !== null) {
            return $existing;
        }

        $case = OnboardingCase::create(['employee_id' => $employee->id, 'application_id' => $applicationId, 'start_date' => $startDate, 'status' => 'draft', 'created_by' => $actorId]);
        $own = Requirement::query()->where('service_type_id', $serviceTypeId)->whereNotNull('service_type_id')->where('is_active', true)->orderBy('position')->get();
        $set = $own->isNotEmpty() ? $own : Requirement::query()->whereNull('service_type_id')->where('is_active', true)->orderBy('position')->get();
        $set->each(fn (Requirement $r) => $case->items()->create(['label' => $r->label, 'kind' => $r->kind, 'required' => $r->required, 'status' => 'pending']));

        return $case;
    }

    /** Terpenuhi: dikecualikan resmi, selesai (manual), atau keadaan datanya memang sudah ada (otomatis). */
    public function satisfied(OnboardingItem $item, Employee $employee): bool
    {
        if ($item->status === 'waived') {
            return true;
        }

        return match ($item->kind) {
            'contract_signed' => $this->contracts->hasSigned($employee->id),
            'account_linked' => $employee->user_id !== null,
            'employee_validated' => in_array($employee->status, ['validated', 'active'], true),
            default => $item->status === 'done',
        };
    }

    /** @return list<string> persyaratan wajib yang belum terpenuhi */
    public function missing(OnboardingCase $case): array
    {
        $employee = Employee::query()->findOrFail($case->employee_id);

        return $case->items()->get()->filter(fn (OnboardingItem $i) => $i->required && ! $this->satisfied($i, $employee))->pluck('label')->values()->all();
    }

    public function visible(User $user): Builder
    {
        $units = [];

        foreach ($this->evaluator->grantsFor($user, 'ONB.view') as $grant) {
            foreach ($grant->scopes as $scope) {
                if ($scope['type'] === ScopeType::Company) {
                    return OnboardingCase::query();
                }

                if ($scope['type'] === ScopeType::Unit && $scope['ref'] !== null) {
                    $units[] = $scope['ref'];
                }
            }
        }

        return OnboardingCase::query()->whereIn('employee_id', DB::table('employee_employments')->whereIn('unit_id', $units)->select('employee_id'));
    }

    /** @param list<string> $statuses */
    public function lock(OnboardingCase $case, array $statuses): OnboardingCase
    {
        Employee::query()->lockForUpdate()->findOrFail($case->employee_id);
        $locked = OnboardingCase::query()->lockForUpdate()->findOrFail($case->id);

        if (! in_array($locked->getAttribute('status'), $statuses, true)) {
            self::fail('case', 'status');
        }

        return $locked;
    }

    /** @param array<string, mixed> $replace */
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('onb::onb.errors.'.$key, $replace)]);
    }
}
