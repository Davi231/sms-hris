# EMP: manajemen employee

Modul: `app/Modules/Employee` (kode PRD `EMP`). Nilai yang belum diputuskan (DEC-01/08) ada di `docs/decisions.md`.

## Model
- `employees`: **satu baris = satu orang seumur hidup** (satu ID/nomor employee). Nomor dari urutan terkunci (`EMP-000001`, format = parameter CFG). Dinonaktifkan lewat status, tidak ada rute atau aksi hapus.
- NIK dan nomor rekening **dienkripsi** (`APP_KEY`), dengan **hash buta** (HMAC) untuk cek duplikat tanpa membuka isi, dan versi **masking** untuk tampilan.
  `APP_KEY` tidak boleh hilang atau berganti tanpa prosedur rotasi.
- `employee_employments`: unit + jabatan (ORG) bertanggal efektif; versi lama tidak diubah. Mengubahnya tidak membuat ID baru (UAT-EMP). Site/proyek = penempatan (ASN).
- `employee_bank_accounts`: hanya rekening yang **sudah disetujui**. Itu satu-satunya sumber untuk payroll (`EmployeeBankReader::activeOn()`); permintaan yang pending tidak ada di tabel ini.
- `employee_changes`: permintaan dan histori perubahan (profile/employment langsung berstatus applied; identity/bank lewat approval APR, nilai baru terenkripsi).

## Alur
Draft → (`ValidateEmployee`) Validated → (`ActivateEmployee`) Active → (`DeactivateEmployee`, ditolak bila masih dirujuk, mis. penempatan aktif) Inactive.
- Kontak (telepon, alamat, kontak darurat) berlaku langsung dengan histori. Field identitas yang ditandai sensitif (`emp.sensitive_fields`) langsung hanya selama draf/validated;
  setelah aktif harus lewat `SubmitSensitiveChange` (jenis `emp.identity`). Rekening selalu lewat `SubmitSensitiveChange` (`emp.bank`), berlaku pada hari disetujui.
- Employee sendiri (scope own) dapat mengubah kontaknya dan mengajukan perubahan sensitif untuk dirinya; tidak ada akses ke orang lain.
- Saat disetujui, `ApplyEmployeeOutcome` memeriksa ulang (NIK unik, employee belum nonaktif) di dalam transaksi keputusan.

## Privasi
Daftar dan detail selalu dimasking. Nilai penuh hanya lewat `RevealSensitiveField`: butuh `EMP.view` pada scope employee itu **dan** hak field (`employee.nik`/`employee.bank_account`, level view) pada penugasan yang sama.
Pembukaan diaudit kritis sebelum nilai dikembalikan (audit gagal = tidak ada nilai); nilai tidak pernah ada di audit, ringkasan, atau sesi.

## Impor (EMP-003)
JSON atau CSV (maks 1 MB, 500 baris): kolom wajib `full_name, nik, join_date, unit_code, position_code`. Preview per baris (NIK dimasking), duplikat DB dan dalam berkas ditolak, unit/jabatan harus sah menurut ORG dan dalam scope pengimpor.
Isi berkas hanya di sesi dan terenkripsi, terikat ke pengguna; penerapan memeriksa ulang berkas. Mode = `emp.import_commit_mode`. Hasilnya employee **draf**.

## Integrasi
- ORG: `OrgReferences` (unit/jabatan yang dipakai employee tidak dinonaktifkan). DOC: pemilik `employee` dengan scope diturunkan di server. ASN mendaftar ke `EmployeeReferences` (penempatan belum selesai mencegah penonaktifan), `EmployeeIntegrations` (scope penempatan), dan `EmployeePanels` (tab Riwayat penempatan).
- Scope daftar (`EmployeeScope`): company, unit (hubungan kerja hari ini), own, subordinates (ORG), serta proyek/site/wilayah selama penempatan berjalan (ASN).

## UI
`/people/employees` (direktori + filter, termasuk **site penempatan** hari ini), `/people/employees/{id}` (tab Profil, Rekening, Dokumen, Histori), `/people/employees/me` (portal Employee), `/people/employees/import`.

## Yang perlu dijalankan di lokal
```bash
php artisan migrate
php artisan db:seed      # EmployeeSeeder: workflow persetujuan awal; permission EMP.view/EMP.import
```
