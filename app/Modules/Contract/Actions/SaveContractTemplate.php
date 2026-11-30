<?php

namespace App\Modules\Contract\Actions;

use App\Models\User;
use App\Modules\Contract\ContractAccess;
use App\Modules\Contract\MergeData;
use App\Modules\Contract\Models\ContractTemplate;
use App\Modules\Contract\Models\TemplateVersion;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Support\Facades\Gate;

/** CTR-001: template baru atau isi versi draf; versi yang sudah disahkan tidak diubah (membuat versi baru). */
class SaveContractTemplate
{
    use Idempotent;

    public function __construct(private readonly ContractAccess $access, private readonly AuditLogger $audit) {}

    /** @param array{code?: mixed, name?: mixed, type?: mixed, body?: mixed} $data */
    public function handle(User $actor, ?ContractTemplate $template, array $data, string $idempotencyKey): ?TemplateVersion
    {
        Gate::forUser($actor)->authorize($template === null ? 'CTR.create' : 'CTR.update', $this->access->company());

        $result = null;

        $this->once('ctr.template.'.$idempotencyKey, function () use ($actor, $template, $data, &$result) {
            $body = trim((string) ($data['body'] ?? ''));
            $unknown = array_diff(MergeData::used($body), MergeData::KEYS);

            if ($body === '' || mb_strlen($body) > 50000) {
                ContractAccess::fail('body', 'body');
            }

            if ($unknown !== []) {
                ContractAccess::fail('body', 'placeholder', ['names' => implode(', ', $unknown)]);
            }

            if ($template === null) {
                $code = strtoupper(trim((string) ($data['code'] ?? '')));
                $name = trim((string) ($data['name'] ?? ''));

                if (! preg_match('/^[A-Z0-9][A-Z0-9_-]{1,29}$/', $code) || ContractTemplate::query()->where('code', $code)->exists()) {
                    ContractAccess::fail('code', 'code');
                }

                if ($name === '' || ! in_array($data['type'] ?? null, ContractTemplate::TYPES, true)) {
                    ContractAccess::fail('name', 'name');
                }

                $row = ContractTemplate::create(['code' => $code, 'name' => mb_substr($name, 0, 120), 'type' => $data['type'], 'status' => 'draft']);
            } else {
                $row = ContractTemplate::query()->lockForUpdate()->findOrFail($template->id);
            }

            $latest = $row->versions()->first();

            if ($latest !== null && $latest->status() === 'in_review') {
                ContractAccess::fail('body', 'in_review');
            }

            if ($latest !== null && in_array($latest->status(), ['draft', 'returned'], true)) {
                $latest->update(['body' => $body, 'last_edited_by' => $actor->getKey()]);
                $version = $latest;
            } else {
                $version = $row->versions()->create(['version' => ($latest?->version ?? 0) + 1, 'body' => $body, 'status' => 'draft', 'created_by' => $actor->getKey(), 'last_edited_by' => $actor->getKey()]);
            }

            $this->audit->record('contract.template.saved', actor: $actor, object: $row, version: $version->version);
            $result = $version->fresh();
        });

        return $result;
    }
}
