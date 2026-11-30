<?php

use App\Models\User;
use App\Modules\Approval\Models\ApprovalWorkflow;
use App\Modules\Assessment\Models\AssessmentTemplate;
use App\Modules\Asset\Models\Asset;
use App\Modules\Benefit\Models\BenefitProgram;
use App\Modules\Client\Models\Client;
use App\Modules\Contract\Models\ContractTemplate;
use App\Modules\Document\Models\Document;
use App\Modules\Employee\Models\Employee;
use App\Modules\Form\Models\FormTemplate;
use App\Modules\Helpdesk\Models\TicketCategory;
use App\Modules\Kpi\Models\KpiTemplate;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Organization\Models\OrgUnit;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ServiceType;
use App\Modules\Rbac\Models\Role;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Shift\Models\ShiftCalendarException;
use App\Modules\Shift\Models\ShiftPattern;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Modules\Site\Models\Region;
use App\Modules\Site\Models\Site;
use App\Modules\Training\Models\Course;

/*
| Daftar master yang dirujuk (guard 2). Isi saat modulnya dibangun, mis.
| \App\Modules\Employee\Models\Employee::class. Guard gagal bila ada model
| master di folder Models tiap modul (app/Modules/<Modul>/Models) yang belum
| terdaftar di sini.
|
| Master menurut PRD: employee, klien, proyek, site, jabatan, unit, template.
*/

return [
    // Daftarkan model master baru di bawah ini saat modulnya dibangun.
    User::class,            // AUTH: akun dinonaktifkan lewat status; SoftDeletes
    ApprovalWorkflow::class, // APR: workflow berversi; versi lama berstatus retired, tidak dihapus
    Document::class, // DOC: dokumen diarsipkan (status), tidak dihapus; tidak ada rute DELETE
    Client::class, // CLI: dinonaktifkan lewat status (inactive), histori status append-only; tidak ada rute DELETE
    ServiceType::class, // PRO: jenis layanan dinonaktifkan (is_active), tidak dihapus
    Project::class, // PRO: ditutup lewat status (closed), riwayat append-only; tidak ada rute DELETE
    Site::class, // SITE: dinonaktifkan lewat status (inactive), riwayat append-only; tidak ada rute DELETE
    Region::class, // SITE: dinonaktifkan (is_active)
    Employee::class, // EMP: dinonaktifkan lewat status (inactive), tidak dihapus; satu ID per orang; tidak ada rute DELETE
    OrgUnit::class, // ORG: dinonaktifkan lewat versi bertanggal efektif (is_active), tidak dihapus; tidak ada rute DELETE
    OrgPosition::class, // ORG: idem
    Role::class, // RBAC: role dicabut (revoked_at); SoftDeletes
    LeaveType::class, // LEV: jenis cuti dinonaktifkan lewat status; tidak ada rute DELETE
    ShiftTemplate::class, // SHF: dinonaktifkan lewat status; versi jam dipertahankan; tidak ada rute DELETE
    ShiftPattern::class, // SHF: idem
    ShiftCalendarException::class, // SHF: idem
    AssessmentTemplate::class, // dinonaktifkan lewat status; tidak ada rute DELETE
    ContractTemplate::class, // dinonaktifkan lewat status; tidak ada rute DELETE
    BenefitProgram::class, // dinonaktifkan lewat status; tidak ada rute DELETE
    TicketCategory::class, // dinonaktifkan lewat status; tidak ada rute DELETE
    FormTemplate::class, // FRM: dipensiunkan lewat status; versi dipertahankan; tidak ada rute DELETE
    KpiTemplate::class, // KPI: idem
    ClaimCategory::class, // dinonaktifkan lewat status; tidak ada rute DELETE
    Asset::class, // dinonaktifkan lewat status; tidak ada rute DELETE
    Course::class, // dinonaktifkan lewat status; tidak ada rute DELETE
];
