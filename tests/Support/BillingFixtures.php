<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Billing\Actions\CreateInvoice;
use App\Modules\Billing\Actions\EditInvoice;
use App\Modules\Billing\Actions\ProgressInvoice;
use App\Modules\Billing\Actions\SaveRate;
use App\Modules\Billing\Database\Seeders\BillingSeeder;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Project\Models\Project;
use App\Support\Approval\ApprovalEngine;
use Illuminate\Support\Str;

/** Pembantu test BIL. Tarif hanya contoh, bukan tarif jasa resmi. */
final class BillingFixtures
{
    public static function boot(): void
    {
        AttendanceFixtures::boot();
        (new BillingSeeder)->run();
    }

    public static function user(array $permissions, array $scopes = [['company']]): User
    {
        return OrgFixtures::user($permissions, $scopes)->fresh();
    }

    public static function finance(): User
    {
        return self::user(['BIL.view', 'BIL.manage', 'BIL.export']);
    }

    public static function reviewer(): User
    {
        return self::user(['BIL.view', 'BIL.review']);
    }

    public static function approver(): User
    {
        return self::user(['BIL.view', 'BIL.approve']);
    }

    public static function rate(User $actor, int $project, int $amount, string $from = '2026-01-01'): void
    {
        app(SaveRate::class)->handle($actor, Project::query()->findOrFail($project), ['unit' => 'person_month', 'rate' => (string) $amount, 'effective_from' => $from], (string) Str::uuid());
    }

    public static function invoice(User $actor, int $project, string $month = '2026-11'): Invoice
    {
        $invoice = app(CreateInvoice::class)->handle($actor, ['project_id' => $project, 'month' => $month], (string) Str::uuid());

        return app(EditInvoice::class)->handle($actor, $invoice, 'calculate', [], (string) Str::uuid())->fresh();
    }

    public static function step(User $actor, Invoice $invoice, string $step, array $data = []): ?Invoice
    {
        return app(ProgressInvoice::class)->handle($actor, $invoice->fresh(), $step, $data, (string) Str::uuid());
    }

    public static function decide(Invoice $invoice, ?User $actor = null): void
    {
        $approval = ApprovalRequest::query()->where('subject_type', Invoice::class)->where('subject_id', $invoice->id)->where('status', 'in_review')->latest('id')->firstOrFail();
        app(ApprovalEngine::class)->decide($approval, $actor ?? self::approver(), 'approve', null, 'bd-'.uniqid());
    }
}
