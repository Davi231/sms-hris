<?php

namespace App\Modules\Guide;

use App\Support\Scope\Access;
use Illuminate\Support\Facades\Route;

/**
 * Daftar topik panduan per portal. Teksnya ada di lang/{id,en}/<portal>.php. Topik tampil bila `can` kosong atau pengguna
 * memegang salah satu izinnya (sama dengan aturan menu: kosmetik, halaman tujuannya tetap dijaga di server).
 * Menu baru atau alur yang berubah harus ikut diperbarui di sini dan di berkas bahasanya.
 */
final class GuideCatalog
{
    public const TOPICS = [
        'management' => [
            'start' => ['group' => 'start', 'can' => [], 'route' => 'profile.edit'],
            'flow' => ['group' => 'start', 'can' => [], 'route' => null],
            'dashboard' => ['group' => 'dashboard', 'can' => ['DASH.view'], 'route' => 'management.home'],
            'inbox' => ['group' => 'inbox', 'can' => [], 'route' => 'approvals.index'],
            'employees' => ['group' => 'people_organization', 'can' => ['EMP.view'], 'route' => 'emp.index'],
            'organization' => ['group' => 'people_organization', 'can' => ['ORG.view'], 'route' => 'org.index'],
            'clients' => ['group' => 'clients_projects', 'can' => ['CLI.view'], 'route' => 'cli.index'],
            'sites' => ['group' => 'clients_projects', 'can' => ['SITE.view'], 'route' => 'site.index'],
            'projects' => ['group' => 'clients_projects', 'can' => ['PRO.view'], 'route' => 'pro.index'],
            'placements' => ['group' => 'clients_projects', 'can' => ['ASN.view'], 'route' => 'asn.index'],
            'manpower' => ['group' => 'clients_projects', 'can' => ['MAN.view'], 'route' => 'man.index'],
            'client_feedback' => ['group' => 'clients_projects', 'can' => ['CPT.view'], 'route' => 'cpt.inbox'],
            'billing' => ['group' => 'clients_projects', 'can' => ['BIL.view'], 'route' => 'bil.index'],
            'schedules' => ['group' => 'time', 'can' => ['SHF.view'], 'route' => 'shf.index'],
            'attendance' => ['group' => 'time', 'can' => ['ATT.view'], 'route' => 'att.index'],
            'leave' => ['group' => 'time', 'can' => ['LEV.view'], 'route' => 'lev.index'],
            'overtime' => ['group' => 'time', 'can' => ['OVT.view'], 'route' => 'ovt.index'],
            'form_templates' => ['group' => 'work_kpi', 'can' => ['FRM.view'], 'route' => 'frm.index'],
            'work_reports' => ['group' => 'work_kpi', 'can' => ['WRK.view'], 'route' => 'wrk.index'],
            'kpi' => ['group' => 'work_kpi', 'can' => ['KPI.view'], 'route' => 'kpi.index'],
            'performance' => ['group' => 'work_kpi', 'can' => ['PER.view'], 'route' => 'per.index'],
            'vacancies' => ['group' => 'recruitment', 'can' => ['ATS.view'], 'route' => 'ats.index'],
            'assessments' => ['group' => 'recruitment', 'can' => ['ASM.view'], 'route' => 'asm.index'],
            'payroll' => ['group' => 'compensation', 'can' => ['PAY.view'], 'route' => 'pay.index'],
            'tax' => ['group' => 'compensation', 'can' => ['TAX.view'], 'route' => 'tax.index'],
            'benefits' => ['group' => 'compensation', 'can' => ['BEN.view'], 'route' => 'ben.index'],
            'reimbursements' => ['group' => 'compensation', 'can' => ['REI.view'], 'route' => 'rei.index'],
            'onboarding' => ['group' => 'hr_administration', 'can' => ['ONB.view'], 'route' => 'onb.index'],
            'contracts' => ['group' => 'hr_administration', 'can' => ['CTR.view'], 'route' => 'ctr.index'],
            'documents' => ['group' => 'hr_administration', 'can' => ['DOC.view'], 'route' => 'documents.index'],
            'assets' => ['group' => 'hr_administration', 'can' => ['AST.view'], 'route' => 'ast.index'],
            'offboarding' => ['group' => 'hr_administration', 'can' => ['OFF.view'], 'route' => 'off.index'],
            'training' => ['group' => 'hr_administration', 'can' => ['TRN.view'], 'route' => 'trn.index'],
            'helpdesk' => ['group' => 'helpdesk', 'can' => ['HLP.view', 'HLP.configure', 'HLP.queue_payroll', 'HLP.queue_tax', 'HLP.technical_queue', 'HLP.queue_equipment', 'HLP.confidential'], 'route' => 'hlp.index'],
            'reports' => ['group' => 'reports', 'can' => ['RPT.view'], 'route' => 'rpt.index'],
            'access' => ['group' => 'settings', 'can' => ['RBAC.view', 'RBAC.preview'], 'route' => 'rbac.roles'],
            'workflows' => ['group' => 'settings', 'can' => ['APR.configure', 'APR.publish'], 'route' => 'approvals.workflows'],
            'configuration' => ['group' => 'settings', 'can' => ['CFG.view', 'CFG.configure', 'CFG.publish'], 'route' => 'cfg.index'],
            'notification_log' => ['group' => 'settings', 'can' => ['NTF.view_log', 'NTF.retry'], 'route' => 'ntf.log'],
            'audit' => ['group' => 'settings', 'can' => ['AUD.view', 'AUD.review', 'AUD.security_log'], 'route' => 'audit.index'],
        ],
        'employee' => [
            'start' => ['group' => 'start', 'can' => [], 'route' => 'profile.edit'],
            'home' => ['group' => 'start', 'can' => [], 'route' => 'employee.home'],
            'attendance' => ['group' => 'daily', 'can' => ['ATT.view'], 'route' => 'att.mine'],
            'schedule' => ['group' => 'daily', 'can' => ['SHF.view'], 'route' => 'shf.mine'],
            'work_report' => ['group' => 'daily', 'can' => ['WRK.view'], 'route' => 'wrk.mine'],
            'leave' => ['group' => 'requests', 'can' => ['LEV.view'], 'route' => 'lev.mine'],
            'overtime' => ['group' => 'requests', 'can' => ['OVT.view'], 'route' => 'ovt.mine'],
            'reimbursement' => ['group' => 'requests', 'can' => ['REI.view'], 'route' => 'rei.mine'],
            'kpi' => ['group' => 'mine', 'can' => ['KPI.view', 'PER.view'], 'route' => 'kpi.mine'],
            'payslip' => ['group' => 'mine', 'can' => ['PAY.view'], 'route' => 'pay.mine'],
            'tax_benefit' => ['group' => 'mine', 'can' => ['TAX.view', 'BEN.view'], 'route' => 'tax.mine'],
            'contracts' => ['group' => 'mine', 'can' => ['CTR.view'], 'route' => 'ctr.mine'],
            'documents' => ['group' => 'mine', 'can' => ['ESS.view'], 'route' => 'ess.documents'],
            'assets' => ['group' => 'mine', 'can' => ['AST.view'], 'route' => 'ast.mine'],
            'training' => ['group' => 'mine', 'can' => ['TRN.view'], 'route' => 'trn.mine'],
            'offboarding' => ['group' => 'mine', 'can' => ['OFF.view'], 'route' => 'off.mine'],
            'helpdesk' => ['group' => 'support', 'can' => ['HLP.view'], 'route' => 'hlp.mine'],
            'inbox' => ['group' => 'support', 'can' => [], 'route' => 'inbox.index'],
        ],
        'client' => [
            'start' => ['group' => 'start', 'can' => [], 'route' => 'profile.edit'],
            'overview' => ['group' => 'client', 'can' => ['CPT.view'], 'route' => 'cpt.home'],
            'feedback' => ['group' => 'client', 'can' => ['CPT.feedback'], 'route' => 'cpt.home'],
        ],
    ];

    /** Topik yang boleh dilihat pengguna saat ini, menurut urutan katalog. @return array<string, array<string, mixed>> */
    public function visible(string $portal): array
    {
        $out = [];

        foreach (self::TOPICS[$portal] ?? [] as $key => $topic) {
            if ($topic['can'] !== [] && ! collect($topic['can'])->contains(fn (string $p) => Access::allows($p))) {
                continue;
            }

            $out[$key] = $topic + [
                'text' => (array) trans("guide::{$portal}.{$key}"),
                'href' => $topic['route'] !== null && Route::has($topic['route']) ? route($topic['route']) : null,
            ];
        }

        return $out;
    }

    /** @param array<string, array<string, mixed>> $topics @return array<string, array<string, mixed>> */
    public function search(array $topics, string $term): array
    {
        if ($term === '') {
            return $topics;
        }

        return array_filter($topics, function (array $topic) use ($term) {
            $text = $topic['text'];
            $haystack = implode(' ', [$text['title'] ?? '', $text['summary'] ?? '', ...($text['steps'] ?? []), ...($text['notes'] ?? [])]);

            return mb_stripos($haystack, $term) !== false;
        });
    }
}
