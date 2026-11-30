<?php

namespace App\Modules\Report;

use App\Models\User;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Support\Scope\AccessEvaluator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Siapa boleh melihat dan mengekspor laporan. Laporan payroll memerlukan izin laporan DAN PAY.view beserta field gaji pada periode itu;
 * izin laporan saja tidak membuka nominal.
 */
class ReportAccess
{
    public const TYPES = ['workforce', 'attendance', 'payroll'];

    public function __construct(private readonly AccessEvaluator $evaluator) {}

    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('rpt::rpt.errors.'.$key, $replace)]);
    }

    /** Jenis laporan yang boleh ditawarkan kepada pengguna. @return list<string> */
    public function types(User $user): array
    {
        return array_values(array_filter(self::TYPES, fn (string $type) => $type !== 'payroll' || $this->periods($user, ['RPT.view'])->isNotEmpty()));
    }

    /** Periode payroll yang nominalnya boleh dibaca. @param list<string> $permissions */
    public function periods(User $user, array $permissions)
    {
        if (! Gate::forUser($user)->allows('PAY.view')) {
            return collect();
        }

        return PayrollPeriod::query()->orderByDesc('id')->limit(36)->get()->filter(fn (PayrollPeriod $p) => $this->payroll($user, $permissions, $p))->values();
    }

    /** @param list<string> $permissions */
    public function payroll(User $user, array $permissions, PayrollPeriod $period): bool
    {
        foreach ([...$permissions, 'PAY.view'] as $permission) {
            if (! $this->allows($user, $permission, $period)) {
                return false;
            }
        }

        return $this->evaluator->simulate($user, 'PAY.view', $period, null, ['field' => 'employee.salary', 'level' => 'view', 'ignore_mfa' => true])->allowed;
    }

    /** Dipakai juga di antrean (tanpa sesi): MFA sudah ditegakkan middleware saat permintaan dibuat. */
    public function allows(User $user, string $permission, ?object $object = null): bool
    {
        return $this->evaluator->simulate($user, $permission, $object, null, ['ignore_mfa' => true])->allowed;
    }

    /** Sidik hak: berubah bila penugasan, versi role, atau scope untuk laporan berubah. Dipakai saat unduh. */
    public function fingerprint(User $user): string
    {
        $parts = [];

        foreach (['RPT.view', 'RPT.export', 'PAY.view'] as $permission) {
            foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
                $parts[$permission][$grant->id] = [$grant->versionId, collect($grant->scopes)->map(fn (array $s) => $s['type']->value.':'.$s['resource_type'].':'.$s['ref'])->sort()->values()->all()];
            }

            if (isset($parts[$permission])) {
                ksort($parts[$permission]);
            }
        }

        return hash('sha256', (string) json_encode($parts));
    }
}
