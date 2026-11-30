<?php

namespace App\Modules\Assignment;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Pemeriksaan sebelum simpan (UI-ASN-01): aturan yang sama dengan penyimpanan, tanpa menyimpan apa pun. */
class PlacementCheck
{
    public function __construct(private readonly AssignmentRules $rules) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  Assignment|null  $current  penempatan asal bila yang diperiksa adalah mutasi
     * @return array<string, list<string>> kosong = tidak ada konflik
     */
    public function conflicts(User $actor, array $data, ?Assignment $current = null): array
    {
        if ($current !== null) {
            Gate::forUser($actor)->authorize('ASN.manage', $current);
            $data = ['employee_id' => $current->employee_id] + $data;
        }

        Gate::forUser($actor)->authorize('ASN.manage', new Assignment(['project_id' => (int) ($data['project_id'] ?? 0), 'site_id' => (int) ($data['site_id'] ?? 0)]));

        try {
            $row = $this->rules->draft($data);

            if ($current !== null) {
                $this->rules->assertMutation($current, $row);
            }

            $this->rules->assert($row, $actor, $current === null ? [] : [$current->id], $data['overfill_reason'] ?? null);
        } catch (ValidationException $e) {
            return $e->errors();
        }

        return [];
    }
}
