<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\BillingRules;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Project\Models\Project;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/** Draf invoice reguler per proyek dan bulan, atau adjustment yang menunjuk invoice terbit. */
class CreateInvoice
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  project_id + month, atau source_id + note */
    public function handle(User $actor, array $data, string $idempotencyKey): ?Invoice
    {
        $source = ($data['source_id'] ?? null) ? Invoice::query()->find((int) $data['source_id']) ?? BillingRules::fail('source_id', 'source') : null;
        $project = $source ? $source->project : Project::query()->find((int) ($data['project_id'] ?? 0)) ?? BillingRules::fail('project_id', 'project');
        Gate::forUser($actor)->authorize('BIL.manage', new SimulatedResource(['project' => [$project->id]]));
        $note = trim((string) ($data['note'] ?? ''));
        $month = (string) ($data['month'] ?? '');

        if ($source && (! in_array($source->getAttribute('status'), ['issued', 'paid'], true) || $note === '')) {
            BillingRules::fail('note', 'adjustment');
        }

        if (! $source && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            BillingRules::fail('month', 'month');
        }

        $result = null;

        $this->once('bil.create.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $project, $source, $month, $note, &$result) {
            // Status invoice asal diperiksa ulang dalam kunci, agar tidak berpacu dengan pembatalannya.
            if ($source && ! in_array(Invoice::query()->lockForUpdate()->findOrFail($source->id)->getAttribute('status'), ['issued', 'paid'], true)) {
                BillingRules::fail('note', 'adjustment');
            }

            $start = $source ? $source->period_start : Carbon::parse($month.'-01');

            try {
                $result = Invoice::create([
                    'project_id' => $project->id, 'kind' => $source ? 'adjustment' : 'regular', 'source_id' => $source?->id, 'period_start' => $start->toDateString(),
                    'period_end' => $source ? $source->period_end->toDateString() : $start->copy()->endOfMonth()->toDateString(), 'regular_key' => $source ? null : $project->id.':'.$month,
                    'note' => mb_substr($note, 0, 500) ?: null, 'status' => 'draft', 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey(), 'contributors' => [(int) $actor->getKey()],
                ]);
            } catch (UniqueConstraintViolationException) {
                BillingRules::fail('month', 'exists');
            }

            $this->audit->record('billing.invoice.created', actor: $actor, object: $result, critical: true, metadata: ['kind' => $result->kind, 'source' => $source?->id]);
        });

        return $result;
    }
}
