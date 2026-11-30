<?php

namespace App\Modules\Rbac\Console;

use App\Models\User;
use App\Modules\Rbac\Models\AssignmentScope;
use App\Modules\Rbac\Models\Role;
use App\Modules\Rbac\Models\RoleAssignment;
use App\Modules\Rbac\Support\AccessChange;
use App\Support\Audit\AuditLogger;
use App\Support\Time\BusinessDate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Jalur satu kali untuk Super Admin pertama (belum ada admin yang bisa menugaskan). Hanya lewat konsol,
 * diaudit, dan menolak dijalankan lagi bila sudah ada pemegang Super Admin aktif.
 * TODO-DEC-08: prosedur pergantian/darurat Super Admin menunggu keputusan.
 */
class BootstrapAdminCommand extends Command
{
    protected $signature = 'rbac:bootstrap-admin {email : Email akun aktif yang dijadikan Super Admin pertama}';

    protected $description = 'Menjadikan satu akun sebagai Super Admin pertama (sekali saja).';

    public function handle(AuditLogger $audit): int
    {
        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($this->argument('email'))])->first();
        $role = Role::query()->where('key', 'super_admin')->first();

        if ($user === null || $role === null) {
            $this->error('Akun atau role super_admin tidak ditemukan. Jalankan db:seed (RbacSeeder) dan pastikan akun ada.');

            return self::FAILURE;
        }

        if (! $user->isActive()) {
            $this->error('Akun harus berstatus Aktif.');

            return self::FAILURE;
        }

        if (RoleAssignment::query()->where('role_id', $role->id)->where('status', 'active')->exists()) {
            $this->error('Super Admin sudah ada. Gunakan UI RBAC untuk penugasan berikutnya.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $role, $audit) {
            $version = $role->versions()->orderBy('version')->firstOrFail();
            $version->update(['status' => 'active', 'activated_at' => now(), 'note' => 'Diaktifkan lewat rbac:bootstrap-admin']);
            $role->update(['current_version_id' => $version->id, 'requires_mfa' => $version->requires_mfa]);

            $assignment = RoleAssignment::create([
                'user_id' => $user->id, 'role_id' => $role->id, 'effective_from' => BusinessDate::today(),
                'status' => 'active', 'reason' => 'Bootstrap Super Admin pertama',
            ]);
            AssignmentScope::create(['assignment_id' => $assignment->id, 'scope_type' => 'company']);

            AccessChange::apply([$user->id]);
            $audit->record('rbac.bootstrap', actor: $user, object: $assignment, critical: true, metadata: ['channel' => 'console']);
        });

        $this->info("{$user->email} sekarang Super Admin. Login berikutnya meminta pendaftaran MFA.");

        return self::SUCCESS;
    }
}
