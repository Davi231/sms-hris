<?php

namespace App\Modules\Reimbursement\Actions;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Document\Scanning\MalwareScanner;
use App\Modules\Document\UploadValidator;
use App\Modules\Employee\Models\Employee;
use App\Modules\Reimbursement\ClaimRules;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Reimbursement\Models\ClaimVersion;
use App\Modules\Reimbursement\Models\ReimbursementClaim;
use App\Support\Approval\ApprovalEngine;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** REI-001/002: ajukan klaim baru atau ajukan ulang yang dikembalikan. Bukti dan kategori wajib; duplikasi dan batas ditandai. */
class SubmitClaim
{
    use Idempotent;

    public function __construct(private readonly ClaimRules $rules, private readonly UploadValidator $validator, private readonly MalwareScanner $scanner, private readonly ApprovalEngine $engine,
        private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data  category_id, expense_date, amount, description, evidence */
    public function handle(User $actor, array $data, string $idempotencyKey, ?ReimbursementClaim $claim = null): ?ReimbursementClaim
    {
        Gate::forUser($actor)->authorize('REI.submit', new SimulatedResource(['owner_user_id' => $actor->getKey()]));
        $employee = Employee::query()->where('user_id', $actor->getKey())->first() ?? ClaimRules::fail('category_id', 'unlinked');

        if ($claim !== null) {
            abort_unless((int) $claim->employee_id === (int) $employee->id, 404);
        }

        $date = (string) ($data['expense_date'] ?? '');
        $amount = trim((string) ($data['amount'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false || $date > BusinessDate::today()) {
            ClaimRules::fail('expense_date', 'date');
        }

        if (! ctype_digit($amount) || (int) $amount < 1 || strlen($amount) > 12) {
            ClaimRules::fail('amount', 'amount');
        }

        if ($description === '' || mb_strlen($description) > 500) {
            ClaimRules::fail('description', 'description');
        }

        $result = null;
        $stored = [];

        try {
            $this->once('rei.submit.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $employee, $claim, $data, $date, $amount, $description, $idempotencyKey, &$result, &$stored) {
                Employee::query()->lockForUpdate()->find($employee->id); // dua klaim serentak diperiksa berurutan
                $row = $claim ? ReimbursementClaim::query()->lockForUpdate()->findOrFail($claim->id) : new ReimbursementClaim(['employee_id' => $employee->id, 'created_by' => $actor->getKey(), 'status' => 'draft', 'version' => 1]);

                if ($claim && $row->getAttribute('status') !== 'returned') {
                    ClaimRules::fail('amount', 'status');
                }

                $category = ClaimCategory::query()->where('status', 'active')->find((int) ($data['category_id'] ?? 0)) ?? ClaimRules::fail('category_id', 'category');
                $placement = Assignment::query()->whereNull('cancelled_at')->where('employee_id', $employee->id)->covering($date)->orderBy('id')->first();
                if ($claim) {
                    // Isi yang dikembalikan disimpan dulu, sebelum ditimpa pengajuan ulang.
                    ClaimVersion::create($row->only(['version', 'category_id', 'expense_date', 'amount', 'description', 'evidence_path', 'evidence_name', 'evidence_mime', 'evidence_sha256', 'flags', 'decision_note']) + ['claim_id' => $row->id]);
                }

                $stored = $this->evidence($data['evidence'] ?? null, $claim !== null);
                $row->fill($stored + ['category_id' => $category->id, 'project_id' => $placement?->project_id, 'site_id' => $placement?->site_id, 'expense_date' => $date,
                    'amount' => (int) $amount, 'description' => $description, 'last_edited_by' => $actor->getKey()]);

                if ($claim) {
                    $row->version++;
                }

                $row->save();
                $row->update(['flags' => $this->rules->flags($row, $category)]);
                $this->engine->submit($row, 'rei.claim', $actor, $row->number().' · '.$employee->employee_number, 'rei.engine.'.$actor->getKey().'.'.$idempotencyKey); // tanpa nominal
                $this->audit->record('reimbursement.claim.submitted', actor: $actor, object: $row, critical: true, version: $row->version, metadata: ['flags' => $row->flags]);
                $result = $row->fresh();
            });
        } catch (Throwable $e) {
            if (isset($stored['evidence_path'])) {
                Storage::disk('reimbursement')->delete($stored['evidence_path']);
            }

            throw $e;
        }

        return $result;
    }

    /** @return array<string, string> kosong = pakai bukti sebelumnya (hanya saat mengajukan ulang) */
    private function evidence(mixed $file, bool $optional): array
    {
        if ($file === null) {
            return $optional ? [] : ClaimRules::fail('evidence', 'evidence');
        }

        try {
            $checked = $this->validator->validate($file, 'other');
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['evidence' => collect($e->errors())->flatten()->all()]);
        }

        if (! $this->scanner->scan($file->getRealPath(), $checked['extension'])->isClean()) {
            ClaimRules::fail('evidence', 'unsafe');
        }

        $path = 'claims/'.now()->format('Y/m').'/'.Str::ulid().'.'.$checked['extension'];
        Storage::disk('reimbursement')->put($path, (string) file_get_contents($file->getRealPath()));

        return ['evidence_path' => $path, 'evidence_name' => $checked['name'], 'evidence_mime' => $checked['mime'], 'evidence_sha256' => $checked['sha256']];
    }
}
