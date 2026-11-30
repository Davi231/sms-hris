<?php

/*
|--------------------------------------------------------------------------
| Kerangka navigasi portal (PRD bagian J)
|--------------------------------------------------------------------------
|
| Label diambil dari kunci common.nav.<portal>.<key>. 'route' berisi nama
| rute; null berarti modul belum ada, item tampil nonaktif. Menu yang
| disembunyikan atau ditampilkan bukan otorisasi: setiap rute tetap dicek
| di server (permission -> scope -> field -> status).
|
*/

return [

    // Management: 12 menu PRD J + Panduan (keputusan pemilik proyek 2026-11-30, di luar PRD). 'can' = izin agar item tampil (kosmetik; rute tetap dijaga di server).
    // 'active' = pola nama rute untuk penanda halaman aktif.
    'management' => [
        ['key' => 'dashboard', 'icon' => 'home', 'route' => 'management.home', 'active' => ['management.home', 'dash.*']],
        ['key' => 'inbox', 'icon' => 'inbox', 'route' => 'inbox.index', 'active' => 'inbox.*'],
        ['key' => 'people_organization', 'icon' => 'users', 'route' => null, 'active' => ['org.*', 'emp.*'], 'routes' => [['emp.index', ['EMP.view']], ['org.index', ['ORG.view']]]],
        ['key' => 'clients_projects', 'icon' => 'building-office-2', 'route' => null, 'active' => ['cli.*', 'pro.*', 'site.*', 'asn.*', 'man.*', 'cpt.*', 'bil.*'], 'routes' => [['cli.index', ['CLI.view']], ['pro.index', ['PRO.view']], ['site.index', ['SITE.view']], ['asn.index', ['ASN.view']], ['man.index', ['MAN.view']], ['cpt.inbox', ['CPT.view']], ['bil.index', ['BIL.view']]]],
        ['key' => 'time', 'icon' => 'clock', 'route' => null, 'active' => ['shf.*', 'att.*', 'lev.*', 'ovt.*'], 'routes' => [['shf.index', ['SHF.view']], ['att.index', ['ATT.view']], ['lev.index', ['LEV.view']], ['ovt.index', ['OVT.view']]]],
        ['key' => 'work_kpi', 'icon' => 'chart-bar-square', 'route' => null, 'active' => ['wrk.*', 'frm.*', 'kpi.*', 'per.*'], 'routes' => [['wrk.index', ['WRK.view']], ['frm.index', ['FRM.view']], ['kpi.index', ['KPI.view']], ['per.index', ['PER.view']]]],
        ['key' => 'recruitment', 'icon' => 'briefcase', 'route' => null, 'active' => ['ats.*', 'asm.*'], 'routes' => [['ats.index', ['ATS.view']], ['asm.index', ['ASM.view']]]],
        ['key' => 'compensation', 'icon' => 'banknotes', 'route' => null, 'active' => ['pay.*', 'tax.*', 'ben.*', 'rei.*'], 'routes' => [['pay.index', ['PAY.view']], ['tax.index', ['TAX.view']], ['ben.index', ['BEN.view']], ['rei.index', ['REI.view']]]],
        ['key' => 'hr_administration', 'icon' => 'clipboard-document-list', 'route' => null, 'active' => ['documents.*', 'ctr.*', 'onb.*', 'ast.*', 'off.*', 'trn.*'], 'routes' => [['onb.index', ['ONB.view']], ['ctr.index', ['CTR.view']], ['documents.index', ['DOC.view']], ['ast.index', ['AST.view']], ['off.index', ['OFF.view']], ['trn.index', ['TRN.view']]]],
        ['key' => 'helpdesk', 'icon' => 'lifebuoy', 'route' => null, 'active' => 'hlp.*', 'routes' => [['hlp.index', ['HLP.view', 'HLP.configure', 'HLP.queue_payroll', 'HLP.queue_tax', 'HLP.technical_queue', 'HLP.queue_equipment', 'HLP.confidential']]]],
        ['key' => 'reports', 'icon' => 'chart-bar', 'route' => null, 'active' => 'rpt.*', 'routes' => [['rpt.index', ['RPT.view']]]],
        ['key' => 'settings', 'icon' => 'cog-6-tooth', 'route' => 'cfg.index', 'active' => ['cfg.*', 'rbac.*', 'approvals.workflows*', 'ntf.*', 'audit.*'], 'routes' => [
            ['cfg.index', ['CFG.view', 'CFG.configure', 'CFG.publish']], ['rbac.roles', ['RBAC.view', 'RBAC.preview']], ['approvals.workflows', ['APR.configure', 'APR.publish']],
            ['ntf.log', ['NTF.view_log', 'NTF.retry']], ['audit.index', ['AUD.view', 'AUD.review', 'AUD.security_log']],
        ]],
        ['key' => 'guide', 'icon' => 'book-open', 'route' => 'guide.index', 'active' => ['guide.index', 'guide.show']],
    ],

    // Employee: 11 menu. Menu bawah (4) ada di 'employee_bottom'; sisanya
    // dari quick access.
    'employee' => [
        ['key' => 'home', 'icon' => 'home', 'route' => null],
        ['key' => 'attendance', 'icon' => 'map-pin', 'route' => 'att.mine', 'active' => 'att.mine*'],
        ['key' => 'schedule', 'icon' => 'calendar-days', 'route' => 'shf.mine', 'active' => 'shf.mine'],
        ['key' => 'work_report', 'icon' => 'document-text', 'route' => 'wrk.mine', 'active' => 'wrk.mine*'],
        ['key' => 'requests', 'icon' => 'paper-airplane', 'route' => 'lev.mine', 'active' => ['lev.mine*', 'ovt.mine*', 'rei.mine*']],
        ['key' => 'kpi', 'icon' => 'chart-bar-square', 'route' => 'kpi.mine', 'active' => ['kpi.mine*', 'per.mine*']],
        ['key' => 'payroll_tax', 'icon' => 'wallet', 'route' => 'pay.mine', 'active' => ['pay.mine*', 'tax.mine', 'ben.mine']],
        ['key' => 'contracts', 'icon' => 'document-check', 'route' => 'ctr.mine', 'active' => 'ctr.mine*'],
        ['key' => 'helpdesk', 'icon' => 'lifebuoy', 'route' => 'hlp.mine', 'active' => 'hlp.mine*'],
        ['key' => 'profile', 'icon' => 'user', 'route' => 'profile.edit'],
        ['key' => 'inbox', 'icon' => 'inbox', 'route' => 'inbox.index', 'active' => 'inbox.*'],
    ],

    // Menu bawah Employee: Home, Activity, Inbox, Profile. 'activity' adalah
    // pintu ke Attendance, Schedule, Work Report, dan Requests.
    'employee_bottom' => [
        ['key' => 'home', 'icon' => 'home', 'route' => 'employee.home', 'active' => 'employee.home'],
        ['key' => 'activity', 'icon' => 'bolt', 'route' => 'ess.activity', 'active' => 'ess.*'],
        ['key' => 'inbox', 'icon' => 'inbox', 'route' => 'inbox.index', 'active' => 'inbox.*'],
        ['key' => 'profile', 'icon' => 'user', 'route' => 'profile.edit', 'active' => ['profile.*', 'emp.me']],
    ],

    // Career: 5 menu. 'contextual' = butuh ID lowongan, tidak punya URL
    // sendiri di navigasi atas.
    'career' => [
        ['key' => 'jobs', 'icon' => 'magnifying-glass', 'route' => 'career.public.jobs', 'active' => 'career.public.*'],
        ['key' => 'job_detail', 'icon' => 'document-text', 'route' => null, 'contextual' => true],
        ['key' => 'apply', 'icon' => 'paper-airplane', 'route' => null, 'contextual' => true],
        ['key' => 'my_applications', 'icon' => 'clipboard-document-list', 'route' => 'car.applications', 'active' => 'car.applications*'],
        ['key' => 'profile', 'icon' => 'user', 'route' => 'car.profile', 'active' => ['car.profile', 'profile.*']],
    ],

];
