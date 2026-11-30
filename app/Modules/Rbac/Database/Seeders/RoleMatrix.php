<?php

namespace App\Modules\Rbac\Database\Seeders;

/**
 * Matriks role awal dari PRD bagian L ("usulan least privilege"), dipakai sebagai DATA AWAL.
 *
 * TODO-DEC-08: role aktual, scope, dan matriks field BELUM disahkan (HR / IT Security).
 * Seluruh isi di sini sementara: semua role dibuat sebagai versi 1 berstatus DRAFT, sehingga
 * tidak ada hak yang berlaku sebelum direviu orang lain dan diaktifkan lewat UI RBAC.
 * Penambahan di luar bagian L ditandai "(+)": PORTAL.*, AUTH.*, RBAC.view/review/approve/preview.
 */
final class RoleMatrix
{
    /** Catatan versi seed: dipakai RbacSeeder untuk mengenali draf yang belum disentuh manusia. */
    public const SEED_NOTE = 'Seed awal dari PRD bagian L (TODO-DEC-08)';

    /** Modul/aksi yang membuat penugasan butuh persetujuan orang kedua (TODO-DEC-08). */
    private const CRITICAL_MODULES = ['RBAC', 'AUTH', 'CFG', 'AUD'];

    private const CRITICAL_ACTIONS = ['approve', 'publish', 'payment', 'reconcile', 'export', 'configure'];

    /** Field sensitif (RBAC-003): kunci => deskripsi. TODO-DEC-08. */
    public const FIELDS = [
        'employee.salary' => 'Gaji',
        'employee.bank_account' => 'Rekening',
        'employee.nik' => 'NIK',
        'payroll.tax_components' => 'Komponen pajak',
        'ticket.confidential' => 'Tiket rahasia',
    ];

    /** Permission di katalog yang TIDAK diberikan ke role mana pun secara bawaan (hanya lewat grant eksplisit; TODO-DEC-08). */
    public const EXTRA_PERMISSIONS = ['HLP.confidential', 'AUD.security_log', 'APR.fallback', 'APR.cancel', 'APR.history', 'CFG.view', 'DOC.archive', 'ORG.view', 'EMP.view', 'EMP.import', 'CLI.view', 'PRO.view', 'SITE.view', 'ASN.view', 'MAN.view'];

    public static function isCritical(string $permission): bool
    {
        [$module, $action] = explode('.', $permission);

        return in_array($module, self::CRITICAL_MODULES, true) || in_array($action, self::CRITICAL_ACTIONS, true);
    }

    /** @return array<string, array{name: string, mfa: bool, scope: string, permissions: list<string>, fields: array<string, string>, note?: string}> */
    public static function roles(): array
    {
        return array_map(fn (array $role) => ['permissions' => array_values($role['permissions'])] + $role, self::definitions());
    }

    /** @return array<string, array<string, mixed>> */
    private static function definitions(): array
    {
        return [
            'super_admin' => [
                'name' => 'Super Admin', 'mfa' => true, 'scope' => 'company',
                'permissions' => self::p('RBAC', ['create', 'update', 'assign', 'revoke', 'view', 'review', 'approve', 'preview'])   // view/review/approve/preview (+)
                    + self::p('CFG', ['view', 'configure', 'publish']) + self::p('AUD', ['review']) + self::p('HLP', ['configure'])
                    + self::p('AUTH', ['create', 'deactivate', 'activate', 'reset_password']) + self::p('NTF', ['view_log', 'retry']) + self::p('APR', ['configure', 'publish']) + self::p('EMP,ORG,CLI,PRO,SITE,ASN,MAN,SHF,ATT,LEV,OVT,FRM,WRK,KPI,PER,ATS,ASM,CTR,ONB,BEN,DOC,DASH,RPT,REI,AST,OFF,TRN,CPT,BIL', ['view']) + self::p('PORTAL', ['management']),            // AUTH.*, PORTAL.* (+)
                'fields' => [],
                'note' => 'Mengelola konfigurasi; bukan otomatis pembaca gaji atau keluhan rahasia. EMP, ORG, CLI, PRO, SITE, ASN, MAN, SHF, ATT, LEV, OVT, FRM, WRK, KPI, PER, ATS, ASM, CTR, ONB, BEN, dan DOC hanya lihat (.view), ditambahkan atas permintaan pemilik proyek agar semua menu yang ada dapat dibuka (DEC-08).',
            ],
            'management' => [
                'name' => 'Management', 'mfa' => true, 'scope' => 'company',
                'permissions' => self::p('BIL', ['view', 'approve']) + self::p('DASH', ['view', 'drill_down', 'export']) + self::p('RPT', ['view', 'drill_down', 'export']) + self::p('PORTAL', ['management']),
                'fields' => [],
            ],
            'hr_general' => [
                'name' => 'HR General', 'mfa' => true, 'scope' => 'unit',
                'permissions' => self::p('TRN', ['view', 'manage', 'download']) + self::p('OFF', ['view']) + self::p('EMP,ORG,CTR,DOC,ONB,OFF,LEV', ['create', 'update', 'submit']) + self::p('BEN', ['maintain', 'view']) + self::p('CTR', ['view', 'download']) + self::p('ONB', ['view']) + self::p('LEV', ['view']) + self::p('DOC', ['view', 'download', 'archive']) + self::p('ORG', ['view']) + self::p('EMP', ['view', 'import']) + self::p('CLI,ASN', ['view']) + self::p('PORTAL', ['management']),
                'fields' => [],
                'note' => 'Rekening/gaji hanya dengan grant field. EMP.view/import dan ORG.view tambahan di luar bagian L. DOC view/download/archive ditambahkan di luar bagian L agar HR dapat membaca dokumen yang diunggahnya (DEC-08).',
            ],
            'hr_manager' => [
                'name' => 'HR Manager', 'mfa' => true, 'scope' => 'unit',
                'permissions' => self::p('TRN', ['view', 'download']) + self::p('OFF', ['view']) + self::p('REI', ['view', 'approve', 'download']) + self::p('EMP,CTR,LEV,ONB,OFF', ['review', 'approve']) + self::p('PER', ['view', 'approve', 'publish']) + self::p('CTR', ['view', 'download']) + self::p('ONB', ['view']) + self::p('LEV,FRM', ['view']) + self::p('ORG', ['view', 'approve']) + self::p('EMP,ASN', ['view']) + self::p('RPT', ['view']) + self::p('APR', ['delegate']) + self::p('PORTAL', ['management']),
                'fields' => [],
            ],
            'recruitment_staff' => [
                'name' => 'Recruitment Staff', 'mfa' => true, 'scope' => 'resource:vacancy',
                'permissions' => self::p('MAN', ['view']) + self::p('ATS,CAR', ['view']) + self::p('CAR', ['download']) + self::p('ASM', ['view']) + self::p('ATS,CAR,ASM', ['create', 'update', 'screen', 'schedule', 'submit']) + self::p('PORTAL', ['management']),
                'fields' => [],
            ],
            'recruitment_manager' => [
                'name' => 'Recruitment Manager', 'mfa' => true, 'scope' => 'resource:vacancy',
                'permissions' => self::p('ATS,ASM', ['review', 'approve']) + self::p('ATS,CAR', ['view']) + self::p('CAR', ['download']) + self::p('ASM', ['view']) + self::p('MAN', ['review']) + self::p('APR', ['delegate']) + self::p('PORTAL', ['management']),
                'fields' => [],
            ],
            'payroll_staff' => [
                'name' => 'Payroll Staff', 'mfa' => true, 'scope' => 'resource:batch',
                'permissions' => self::p('OFF', ['view', 'settle']) + self::p('REI', ['view']) + self::p('HLP', ['queue_payroll']) + self::p('PAY', ['view', 'calculate', 'adjust', 'submit']) + self::p('ATT,OVT', ['view']) + self::p('OVT', ['export']) + self::p('PORTAL', ['management']),
                'fields' => ['employee.salary' => 'edit', 'employee.bank_account' => 'view', 'payroll.tax_components' => 'view'],
            ],
            'payroll_manager' => [
                'name' => 'Payroll Manager', 'mfa' => true, 'scope' => 'resource:batch',
                'permissions' => self::p('PAY', ['view', 'review', 'approve', 'publish']) + self::p('APR', ['delegate']) + self::p('PORTAL', ['management']),
                'fields' => ['employee.salary' => 'view', 'employee.bank_account' => 'view', 'payroll.tax_components' => 'view'],
            ],
            'tax_staff' => [
                'name' => 'Tax Staff', 'mfa' => true, 'scope' => 'unit',
                'permissions' => self::p('HLP', ['queue_tax']) + self::p('TAX', ['view', 'calculate', 'review', 'export']) + self::p('PAY', ['view']) + self::p('PORTAL', ['management']),
                'fields' => ['payroll.tax_components' => 'edit', 'employee.nik' => 'view'],
                'note' => 'Tidak melihat rekening tanpa grant.',
            ],
            'finance' => [
                'name' => 'Finance', 'mfa' => true, 'scope' => 'resource:batch',
                'permissions' => self::p('BIL', ['view', 'export']) + self::p('REI', ['view', 'configure', 'download']) + self::p('PAY,REI', ['payment', 'reconcile']) + self::p('PAY', ['view']) + self::p('BIL', ['manage']) + self::p('PORTAL', ['management']),
                'fields' => ['employee.bank_account' => 'view'],
                'note' => 'BIL adalah P2.',
            ],
            'compensation_benefit' => [
                'name' => 'Compensation & Benefit', 'mfa' => true, 'scope' => 'unit',
                'permissions' => self::p('BEN', ['manage', 'reconcile', 'view']) + self::p('PAY', ['view']) + self::p('PORTAL', ['management']),
                'fields' => [],
            ],
            'operations_manager' => [
                'name' => 'Operations Manager', 'mfa' => true, 'scope' => 'project',
                'permissions' => self::p('BIL', ['view', 'review']) + self::p('CPT', ['view', 'review']) + self::p('DASH', ['view', 'drill_down']) + self::p('CLI,PRO,SITE,ASN,MAN,SHF,ATT,WRK', ['manage', 'review']) + self::p('WRK', ['view', 'export']) + self::p('CLI,PRO,SITE,ASN,MAN,SHF,ATT,KPI,PER', ['view']) + self::p('KPI,PER', ['review']) + self::p('FRM', ['view', 'publish']) + self::p('APR', ['delegate']) + self::p('PORTAL', ['management']),
                'fields' => [],
                'note' => 'Tanpa gaji pribadi.',
            ],
            'area_coordinator' => [
                'name' => 'Area Coordinator', 'mfa' => true, 'scope' => 'region',
                'permissions' => self::p('ASN,SHF,ATT,WRK', ['manage', 'review']) + self::p('WRK', ['view', 'export']) + self::p('ASN,MAN,SHF,ATT', ['view']) + self::p('MAN', ['submit']) + self::p('PORTAL', ['management']),
                'fields' => [],
            ],
            'site_supervisor' => [
                'name' => 'Site Supervisor', 'mfa' => true, 'scope' => 'site',
                'permissions' => self::p('TRN', ['view']) + self::p('DASH', ['view', 'drill_down']) + self::p('ATT,WRK,LEV,OVT,PER', ['review']) + self::p('SHF', ['edit', 'view']) + self::p('ATT,LEV,OVT,WRK,PER', ['view']) + self::p('PORTAL', ['management']),
                'fields' => [],
                'note' => 'SHF.edit hanya jika diberi grant.',
            ],
            'attendance_admin' => [
                'name' => 'Attendance Admin', 'mfa' => true, 'scope' => 'site',
                'permissions' => self::p('ATT,SHF', ['configure', 'correct', 'import', 'publish']) + self::p('SITE,SHF,ATT', ['view']) + self::p('ATT', ['export']) + self::p('PORTAL', ['management']),
                'fields' => [],
            ],
            'performance_admin' => [
                'name' => 'Performance Admin', 'mfa' => true, 'scope' => 'unit',
                'permissions' => self::p('KPI,PER,FRM', ['configure', 'assign', 'calculate', 'submit']) + self::p('FRM,KPI,PER', ['view']) + self::p('PORTAL', ['management']),
                'fields' => [],
                'note' => 'Publish hanya dengan grant terpisah.',
            ],
            'helpdesk_staff' => [
                'name' => 'Helpdesk Staff', 'mfa' => true, 'scope' => 'resource:category',
                'permissions' => self::p('HLP', ['view', 'assign', 'reply', 'resolve', 'export']) + self::p('PORTAL', ['management']),
                'fields' => [],
                'note' => 'Tiket rahasia memerlukan grant khusus.',
            ],
            'it_support' => [
                'name' => 'IT Support', 'mfa' => true, 'scope' => 'company',
                'permissions' => self::p('HLP', ['technical_queue']) + self::p('PORTAL', ['management']),
                'fields' => [],
                'note' => 'Tanpa akses konten payroll/HR; AUD security log hanya bila grant.',
            ],
            'general_affairs' => [
                'name' => 'General Affairs', 'mfa' => true, 'scope' => 'site',
                'permissions' => self::p('AST', ['view']) + self::p('AST', ['manage']) + self::p('HLP', ['queue_equipment']) + self::p('PORTAL', ['management']),
                'fields' => [],
            ],
            'auditor' => [
                'name' => 'Auditor', 'mfa' => true, 'scope' => 'company',
                'permissions' => self::p('AUD,RPT', ['view', 'export']) + self::p('PORTAL', ['management']),
                'fields' => [],
                'note' => 'Read-only; rentang waktu dan objek audit terbatas.',
            ],
            'employee' => [
                'name' => 'Employee', 'mfa' => false, 'scope' => 'own',
                'permissions' => self::p('TRN', ['view']) + self::p('OFF', ['view']) + self::p('AST', ['view']) + self::p('ESS,ATT,WRK,LEV,OVT,REI,HLP', ['submit', 'view']) + self::p('EMP', ['view', 'submit']) + self::p('SHF,KPI,PER,PAY,TAX,CTR,DOC', ['view', 'download']) + self::p('BEN', ['view']) + self::p('PORTAL', ['employee']),
                'fields' => ['employee.salary' => 'view', 'employee.bank_account' => 'view', 'employee.nik' => 'view', 'payroll.tax_components' => 'view'],
                'note' => 'Hasil hanya jika published; tidak edit gaji atau KPI final.',
            ],
            'applicant' => [
                'name' => 'Applicant', 'mfa' => false, 'scope' => 'own',
                'permissions' => self::p('CAR', ['view', 'apply', 'track']) + self::p('PORTAL', ['career']),
                'fields' => [],
                'note' => 'Tidak mengakses ATS internal.',
            ],
            'client_pic' => [
                'name' => 'Client PIC (P2)', 'mfa' => false, 'scope' => 'project',
                'permissions' => self::p('PORTAL', ['client']) + self::p('CPT', ['view', 'feedback']),
                'fields' => [],
                'note' => 'P2. Tanpa data gaji, pajak, CV, atau keluhan.',
            ],
        ];
    }

    /**
     * Katalog permission = gabungan semua permission role di atas.
     *
     * @return list<string>
     */
    public static function permissions(): array
    {
        return array_values(array_unique(array_merge(self::EXTRA_PERMISSIONS, ...array_values(array_map(fn ($r) => $r['permissions'], self::roles())))));
    }

    /**
     * @param  string  $modules  "EMP,ORG" (dipisah koma)
     * @param  list<string>  $actions
     * @return array<string, string> permission => permission (kunci memudahkan penggabungan unik dengan +)
     */
    private static function p(string $modules, array $actions): array
    {
        $out = [];
        foreach (explode(',', $modules) as $module) {
            foreach ($actions as $action) {
                $out["{$module}.{$action}"] = "{$module}.{$action}";
            }
        }

        return $out;
    }
}
