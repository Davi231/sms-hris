<?php

namespace App\Modules\Career\Actions;

use App\Models\User;
use App\Modules\Career\CareerAccess;
use App\Modules\Career\Models\Application;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;

/** CAR-004: pelamar menarik lamarannya sendiri selama belum selesai. Barisnya tetap ada; boleh melamar lagi selama lowongan terbuka. */
class WithdrawApplication
{
    use Idempotent;

    public function __construct(private readonly CareerAccess $access, private readonly AuditLogger $audit) {}

    public function handle(User $actor, Application $application, ?string $reason, string $idempotencyKey): ?Application
    {
        $this->access->authorizeOwn($actor);
        abort_if($application->user_id !== $actor->getKey(), 404);

        $result = null;

        $this->once('car.withdraw.'.$idempotencyKey, function () use ($actor, $application, $reason, &$result) {
            $locked = Application::query()->lockForUpdate()->findOrFail($application->id);

            if (! in_array($locked->getAttribute('status'), Application::WITHDRAWABLE, true)) {
                CareerAccess::fail('application', 'not_withdrawable');
            }

            $reason = trim((string) $reason);
            $locked->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdraw_reason' => $reason === '' ? null : mb_substr($reason, 0, 500)]);
            $this->audit->record('career.application.withdrawn', actor: $actor, object: $locked, metadata: ['reference' => $locked->reference]);

            $result = $locked->fresh();
        });

        return $result;
    }
}
