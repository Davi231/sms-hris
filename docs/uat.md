# UAT lintas portal

Skenario otomatis memakai data dan angka contoh; UAT bersama client belum dilakukan.

## Otomatis (test lulus)
| Skenario | Test |
|---|---|
| E2E-01 hiring sampai onboarding | `tests/Feature/HiringScenarioTest.php` |
| E2E-04 payroll dua gaji, bayar, koreksi; UX-04 | `tests/Feature/PayrollScenarioTest.php` |
| E2E-05 akses negatif lintas role, site, field; UX-05, UX-06 | `tests/Feature/AccessScenarioTest.php` |
| E2E-06 helpdesk dua antrean, SLA, reopen; UX-10 | `tests/Feature/HelpdeskScenarioTest.php` |
| UAT-REI klaim tidak dibayar dua kali | `app/Modules/Reimbursement/Tests` |
| UAT-AST satu pemegang aktif | `app/Modules/Asset/Tests` |
| UAT-OFF akun keluar tidak bisa login | `app/Modules/Offboarding/Tests` |
| UAT-TRN riwayat sertifikat | `app/Modules/Training/Tests` |
| UAT-CPT PIC tidak melihat proyek lain | `app/Modules/ClientPortal/Tests` |
| UAT-BIL tarif baru tidak mengubah invoice terbit | `app/Modules/Billing/Tests` |
| Penilaian kinerja | `tests/Feature/PerformanceScenarioTest.php` |

## Formulir
`tests/Feature/Forms/` menekan setiap formulir kirim (262 rute) dan formulir saring dari halaman yang tampil. Dijalankan juga di MySQL sementara pada 2026-11-30 (14 test lulus). Tidak mencakup komponen Livewire, JavaScript (dialog, GPS, kamera), isian salah, dan tampilan.

## Manual (belum dijalankan)
- [ ] Management: rekrutmen → kontrak → onboarding → penempatan → jadwal, di browser.
- [ ] Employee (360 dan 390 px): clock in/out dengan GPS dan kamera ponsel asli, laporan kerja, cuti, lembur, slip, helpdesk, Aktivitas, Dokumen.
- [ ] Career (360 dan 390 px): daftar, profil, lamar, lacak.
- [ ] Client: login PIC, ringkasan proyek, ekspor, evaluasi.
- [ ] Fase 7 Management: klaim → bayar; aset → serah → kembali; offboarding sampai arsip; pelatihan → sertifikat; tarif → invoice terbit.
- [ ] Keyboard dan zoom 200% (UX-11); dialog konfirmasi; unggah dan unduh berkas.
- [ ] Notifikasi, antrean, dan jadwal berjalan di server.
- [ ] Rekonsiliasi migrasi (`docs/migration.md`) dan parallel run payroll.
- [ ] Uji bersamaan MySQL penuh (`composer test:concurrency`), termasuk skenario baru untuk Fase 4–7.
