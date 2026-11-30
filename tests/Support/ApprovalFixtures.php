<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Approval\ApprovalTypes;
use App\Modules\Approval\Events\ApprovalFinalized;
use App\Modules\Approval\Events\ApprovalSubmitted;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Approval\Models\ApprovalWorkflowStep;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Models\ApprovalSubject;

/** Pembantu test APR: tabel transaksi uji, jenis transaksi, workflow aktif, dan pengguna dengan permission. */
final class ApprovalFixtures
{
    public const TYPE = 'test.item';

    public static function boot(): void
    {
        Schema::create('guard_approval_subjects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('creator_id');
            $table->string('approval_status')->default('draft');
            $table->unsignedBigInteger('site_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedInteger('version')->default(1);
        });

        app(ApprovalTypes::class)->register(self::TYPE);

        // Modul domain menerapkan status pada transaksinya sendiri saat event approval (di dalam transaksi yang sama).
        Event::listen(ApprovalSubmitted::class, fn ($e) => self::apply($e->request, 'in_review'));
        Event::listen(ApprovalFinalized::class, fn ($e) => self::apply($e->request, $e->outcome));
    }

    private static function apply($request, string $status): void
    {
        if ($request->subject_type === ApprovalSubject::class) {
            ApprovalSubject::query()->whereKey($request->subject_id)->update(['approval_status' => $status]);
        }
    }

    public static function user(array $permissions = [], array $scopes = [['company']], array $attributes = []): User
    {
        $user = User::factory()->create($attributes);

        if ($permissions !== []) {
            Rbac::grant($user, Rbac::role('apr-'.$user->id, $permissions), $scopes);
        }

        return $user;
    }

    /**
     * @param  list<array{0: int, 1: string, 2: string, 3?: string, 4?: int}>  $steps  [position, nama, permission, fallback?, slot?]
     * @param  array{0: string, 1?: mixed, 2?: mixed}  $scope  ['company'] | ['site', 9] | ['resource', 'batch', 4]
     */
    public static function workflow(array $steps, string $type = self::TYPE, array $scope = ['company'], bool $separation = true, string $status = 'active', int $version = 1, ?string $from = null): ApprovalWorkflow
    {
        $workflow = ApprovalWorkflow::create([
            'transaction_type' => $type, 'name' => 'WF '.$version, 'scope_type' => $scope[0],
            'resource_type' => $scope[0] === 'resource' ? $scope[1] : null, 'scope_ref' => $scope[0] === 'resource' ? ($scope[2] ?? null) : ($scope[1] ?? null),
            'scope_key' => implode(':', array_filter($scope, fn ($v) => $v !== null)), 'version' => $version, 'status' => $status,
            'effective_from' => $from ?? BusinessDate::now()->subDay()->toDateString(), 'separation_of_duties' => $separation, 'created_by' => 1, 'last_edited_by' => 1,
        ]);

        foreach ($steps as $step) {
            ApprovalWorkflowStep::create([
                'workflow_id' => $workflow->id, 'position' => $step[0], 'slot' => $step[4] ?? 1, 'name' => $step[1], 'permission' => $step[2],
                'fallback_permission' => $step[3] ?? 'APR.fallback',
            ]);
        }

        return $workflow;
    }

    public static function subject(User $creator, array $attributes = []): ApprovalSubject
    {
        return ApprovalSubject::create($attributes + ['creator_id' => $creator->id])->fresh();
    }
}
