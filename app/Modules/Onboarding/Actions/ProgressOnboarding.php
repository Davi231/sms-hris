<?php

namespace App\Modules\Onboarding\Actions;

use App\Models\User;
use App\Modules\Employee\EmployeeIntake;
use App\Modules\Onboarding\Models\OnboardingCase;
use App\Modules\Onboarding\Onboarding;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Scope\SimulatedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Facades\Gate;

/** WF-ONB: tetapkan PIC, verifikasi, siap ditempatkan, aktifkan pada tanggal mulai, atau batalkan. */
class ProgressOnboarding
{
    use Idempotent;

    public function __construct(private readonly Onboarding $onboarding, private readonly EmployeeIntake $intake, private readonly AuditLogger $audit) {}

    /** langkah => [izin, status asal] */
    public const STEPS = [
        'pic' => ['ONB.update', ['draft', 'checklist', 'verified', 'ready']], 'verify' => ['ONB.approve', ['draft', 'checklist']], 'ready' => ['ONB.update', ['verified']],
        'activate' => ['ONB.approve', ['ready']], 'cancel' => ['ONB.update', ['draft', 'checklist', 'verified', 'ready']],
    ];

    /** @param array{pic?: mixed, reason?: mixed} $data */
    public function handle(User $actor, OnboardingCase $case, string $step, array $data, string $idempotencyKey): ?OnboardingCase
    {
        [$permission, $from] = self::STEPS[$step] ?? abort(404);
        Gate::forUser($actor)->authorize($permission, new SimulatedResource($case->scopeAttributes()));

        $result = null;

        $this->once('onb.step.'.$idempotencyKey, function () use ($actor, $case, $step, $from, $data, &$result) {
            $locked = $this->onboarding->lock($case, $from);

            if ($step === 'pic') {
                $name = trim((string) ($data['pic'] ?? ''));
                $pic = User::query()->where('username', $name)->orWhere('email', $name)->first() ?? Onboarding::fail('pic', 'pic');
                $locked->update(['pic_user_id' => $pic->id]);
            } elseif ($step === 'verify') {
                $missing = $this->onboarding->missing($locked);

                if ($missing !== []) {
                    Onboarding::fail('case', 'missing', ['names' => implode(', ', $missing)]);
                }

                $locked->update(['status' => 'verified', 'verified_by' => $actor->getKey(), 'verified_at' => now()]);
            } elseif ($step === 'ready') {
                $locked->update(['status' => 'ready']);
            } elseif ($step === 'activate') {
                if ($locked->start_date->toDateString() > BusinessDate::today()) {
                    Onboarding::fail('case', 'not_started');
                }

                $missing = $this->onboarding->missing($locked);

                if ($missing !== []) {
                    Onboarding::fail('case', 'missing', ['names' => implode(', ', $missing)]);
                }

                if (! $this->intake->activate($actor, $locked->employee)) {
                    Onboarding::fail('case', 'not_validated');
                }

                $locked->update(['status' => 'active', 'activated_by' => $actor->getKey(), 'activated_at' => now()]);
            } else {
                $reason = trim((string) ($data['reason'] ?? ''));

                if ($reason === '') {
                    Onboarding::fail('reason', 'reason');
                }

                $locked->update(['status' => 'cancelled', 'reason' => mb_substr($reason, 0, 500)]);
            }

            $this->audit->record('onboarding.'.$step, actor: $actor, object: $locked, critical: $step !== 'pic');
            $result = $locked->fresh();
        });

        return $result;
    }
}
