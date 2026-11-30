<?php

namespace App\Modules\Helpdesk;

use App\Models\User;
use App\Modules\Approval\ApproverDirectory;
use App\Modules\Employee\Models\Employee;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Site\Models\Site;
use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\ScopeType;
use App\Support\Scope\SimulatedResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Siapa boleh melihat dan menangani tiket. Tiap antrean punya izin sendiri; tiket rahasia hanya untuk HLP.confidential (tidak ada role bawaan
 * yang memegangnya) dan tidak pernah jatuh ke antrean umum. Antrean umum juga memerlukan izin aksinya (assign/reply/resolve). TODO-DEC-07/08
 */
class TicketAccess
{
    public const QUEUES = [
        'general' => 'HLP.view', 'payroll' => 'HLP.queue_payroll', 'tax' => 'HLP.queue_tax', 'technical' => 'HLP.technical_queue',
        'equipment' => 'HLP.queue_equipment', 'confidential' => 'HLP.confidential',
    ];

    private const ACTIONS = ['assign' => 'HLP.assign', 'reply' => 'HLP.reply', 'resolve' => 'HLP.resolve'];

    public function __construct(private readonly AccessEvaluator $evaluator, private readonly ApproverDirectory $directory) {}

    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('hlp::hlp.errors.'.$key, $replace)]);
    }

    public function isOwner(User $user, Ticket $ticket): bool
    {
        return $ticket->employee->user_id !== null && (int) $ticket->employee->user_id === (int) $user->getKey();
    }

    /** Petugas tidak pernah menangani tiketnya sendiri. */
    public function agentCan(User $user, Ticket $ticket, string $action = 'view'): bool
    {
        if ($this->isOwner($user, $ticket) || ! Gate::forUser($user)->allows(self::QUEUES[$ticket->queue], $ticket)) {
            return false;
        }

        return $action === 'view' || $ticket->queue !== 'general' || Gate::forUser($user)->allows(self::ACTIONS[$action], $ticket);
    }

    /** Tidak boleh melihat: 404 (keberadaan tidak dibocorkan). Boleh melihat tetapi tidak boleh bertindak: 403. */
    public function authorizeAgent(User $user, Ticket $ticket, string $action = 'view'): void
    {
        abort_unless($this->agentCan($user, $ticket), 404);
        abort_unless($this->agentCan($user, $ticket, $action), 403);
    }

    /** Pemegang izin antrean yang jangkauannya mencakup atribut ini, selain pemilik tiket. @return Collection<int, User> */
    public function holders(string $queue, array $attributes): Collection
    {
        $owner = $attributes['owner_user_id'] ?? null;

        return $this->directory->eligible(self::QUEUES[$queue], new SimulatedResource($attributes))->reject(fn (User $u) => (int) $u->getKey() === (int) $owner)->values();
    }

    /** Daftar tiket petugas: hanya antrean dan jangkauan miliknya. Dipakai daftar, pencarian, dan ekspor (UX-10). */
    public function visible(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $outer) use ($user) {
            $outer->whereRaw('1 = 0');

            foreach (self::QUEUES as $queue => $permission) {
                foreach ($this->evaluator->grantsFor($user, $permission) as $grant) {
                    foreach ($grant->scopes as $scope) {
                        $type = $scope['type'];
                        $ref = $scope['ref'];

                        if ($type === ScopeType::Own || $type === ScopeType::Subordinates || ($type !== ScopeType::Company && $ref === null)
                            || ($type === ScopeType::Resource && ($scope['resource_type'] ?? null) !== 'category')) {
                            continue;
                        }

                        $outer->orWhere(function (Builder $q) use ($queue, $type, $ref) {
                            $q->where('queue', $queue);

                            match ($type) {
                                ScopeType::Unit => $q->where('unit_id', $ref),
                                ScopeType::Project => $q->where('project_id', $ref),
                                ScopeType::Site => $q->where('site_id', $ref),
                                ScopeType::Region => $q->whereIn('site_id', Site::query()->where('region_id', $ref)->select('id')),
                                ScopeType::Resource => $q->where('category_id', $ref),
                                default => null,
                            };
                        });
                    }
                }
            }
        })->whereNotIn('employee_id', Employee::query()->where('user_id', $user->getKey())->select('id'));
    }
}
