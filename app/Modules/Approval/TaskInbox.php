<?php

namespace App\Modules\Approval;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use Illuminate\Support\Collection;

/** APR-002: hanya tugas aktif (posisi saat ini, belum terisi) yang boleh dikerjakan pengguna dalam scope-nya. */
class TaskInbox
{
    public function __construct(private readonly SlotResolver $slots) {}

    /** @return Collection<int, array{request: ApprovalRequest, step: array<string, mixed>, via: string, on_behalf_of: ?int}> */
    public function tasksFor(User $user): Collection
    {
        return ApprovalRequest::query()->with('requester')->where('status', 'in_review')->orderBy('submitted_at')->get()
            ->map(function (ApprovalRequest $request) use ($user) {
                if ($request->requester_id === $user->getKey() && ($request->workflow_snapshot['workflow']['separation_of_duties'] ?? true)) {
                    return null;
                }

                $match = $this->slots->resolve($request, $user);

                return $match === null ? null : [
                    'request' => $request, 'step' => $match[0], 'on_behalf_of' => $match[1],
                    'via' => $match[2] ? 'fallback' : ($match[1] !== null ? 'delegated' : 'direct'),
                ];
            })->filter()->values();
    }
}
