<?php

namespace App\Modules\Asset\Actions;

use App\Models\User;
use App\Modules\Asset\AssetRules;
use App\Modules\Asset\Models\Asset;
use App\Modules\Asset\Models\Handover;
use App\Modules\Employee\Models\Employee;
use App\Modules\Site\Models\Site;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\EmployeeRecordScope;
use App\Support\Time\BusinessDate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;

/** AST-002: serahkan unit ke karyawan atau site (satu pemegang aktif), atau keluarkan barang habis pakai dari stok. */
class HandOverAsset
{
    use Idempotent;

    public function __construct(private readonly EmployeeRecordScope $scope, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  employee_number atau site_id, quantity, assigned_on, note */
    public function handle(User $actor, Asset $asset, array $data, string $idempotencyKey): ?Handover
    {
        Gate::forUser($actor)->authorize('AST.manage', $asset);
        $number = strtoupper(trim((string) ($data['employee_number'] ?? '')));
        $siteId = (int) ($data['site_id'] ?? 0) ?: null;

        if (($number === '') === ($siteId === null)) {
            AssetRules::fail('employee_number', 'target');
        }

        $employee = $number === '' ? null : (Employee::query()->where('employee_number', $number)->first() ?? AssetRules::fail('employee_number', 'employee'));

        if ($employee) {
            Gate::forUser($actor)->authorize('AST.manage', $this->scope->subject($employee));
        }

        $site = $siteId ? (Site::query()->find($siteId) ?? AssetRules::fail('site_id', 'site')) : null;
        $date = (string) ($data['assigned_on'] ?? '') ?: BusinessDate::today();

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > BusinessDate::today()) {
            AssetRules::fail('assigned_on', 'date');
        }

        $result = null;

        $this->once('ast.handover.'.$asset->id.'.'.$idempotencyKey, function () use ($actor, $asset, $data, $employee, $site, $date, &$result) {
            $row = Asset::query()->lockForUpdate()->findOrFail($asset->id);

            if ($employee && $employee->status === 'inactive') {
                AssetRules::fail('employee_number', 'inactive');
            }

            $quantity = 1;

            if ($row->isUnit()) {
                if ($row->status !== 'available') {
                    AssetRules::fail('employee_number', 'not_available');
                }
            } else {
                $quantity = (int) ($data['quantity'] ?? 0);

                if ($row->status === 'retired' || $quantity < 1 || $quantity > $row->stock) {
                    AssetRules::fail('quantity', 'stock_short', ['stock' => $row->stock]);
                }
            }

            try {
                $result = Handover::create([
                    'asset_id' => $row->id, 'employee_id' => $employee?->id, 'site_id' => $site?->id, 'quantity' => $quantity, 'assigned_on' => $date, 'condition_out' => $row->condition,
                    'note' => mb_substr(trim((string) ($data['note'] ?? '')), 0, 500) ?: null, 'handed_by' => $actor->getKey(),
                    'outcome' => $row->isUnit() ? null : 'consumed', 'open_key' => $row->isUnit() ? 'asset-'.$row->id : null,
                ]);
            } catch (UniqueConstraintViolationException) {
                AssetRules::fail('employee_number', 'not_available'); // UAT-AST: dua penyerahan serentak
            }

            $row->update($row->isUnit() ? ['status' => 'assigned'] : ['stock' => $row->stock - $quantity]);
            $this->audit->record('asset.handed_over', actor: $actor, object: $row, metadata: ['handover' => $result->id, 'employee' => $employee?->id, 'site' => $site?->id, 'quantity' => $quantity]);
        });

        return $result;
    }
}
