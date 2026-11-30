# ORG: struktur organisasi

Modul: `app/Modules/Organization` (kode PRD `ORG`). Nilai yang belum diputuskan (DEC-01) ada di `docs/decisions.md`.

## Model
- **Unit** (`org_units`) dan **jabatan** (`org_positions`): id dan kode stabil. Nama, induk/unit, level, dan status aktif hidup di **versi bertanggal efektif**
  (`*_versions`). Versi berlaku sampai versi berikutnya mulai; baris lama tidak pernah diubah, jadi bagan "per tanggal X" akurat. Tidak ada hard delete dan tidak ada rute DELETE:
  menonaktifkan = versi baru dengan `is_active = false`.
- **Atasan** (`org_supervisor_links`): satu versi atasan per bawahan (akun pengguna) mulai tanggal efektif; supervisor null = tanpa atasan.
- Unit bertipe `department` (departemen internal) atau `service_group` (kelompok layanan). Jenis layanan (19) milik PRO/ASN.

## Alur dan approval
Draf → ajukan (`SubmitOrgChange`) → approval APR (jenis `org.unit`, `org.position`, `org.supervisor`, tahap `ORG.approve`) → Active pada tanggal efektif.
Status versi: draft, in_review, returned, active, rejected, cancelled. Satu versi terbuka per unit/jabatan/bawahan (draf dan returned diubah di tempat; in_review ditolak).
`ApplyOrgOutcome` menerapkan hasil approval di dalam transaksi keputusan.

## Aturan (`OrgRules`, satu tempat)
Dipakai saat simpan, saat ajukan, dan **sekali lagi saat disetujui** (terhadap versi yang sudah aktif), sehingga dua pengajuan yang saling bertentangan tidak bisa lolos bersamaan.
- Siklus hierarki ditolak untuk unit dan atasan: diri sendiri, langsung (A↔B), tidak langsung (A→B→C→A), dan siklus yang baru muncul pada tanggal efektif mendatang.
- Kedalaman maksimum (`org.max_depth`), bentrok tanggal efektif, tanggal tidak di masa lalu, induk/unit harus aktif pada tanggal itu.
- Unit/jabatan yang masih punya unit anak aktif, jabatan aktif, atau dirujuk modul lain (`OrgReferences`) tidak boleh dinonaktifkan.

## Integrasi
- `OrgSubordinateResolver` menggantikan `NullSubordinateResolver`: scope `subordinates` bekerja dari rantai atasan pada tanggal itu.
- Modul lain mendaftarkan pencacah rujukan: `app(OrgReferences::class)->register('unit', fn (int $id, CarbonInterface $on): int => ...)`.
- `OrgGraph` membaca struktur per tanggal (`unitVersionOn`, `unitsOn`, `tree`, `descendants`, `supervisorOn`).

## UI
`/people/organization` (tab Unit, Jabatan, Atasan, Bagan), `/people/organization/units/{id}`, `/people/organization/positions/{id}`. Daftar dan bagan dibatasi scope (`OrgScope`); objek di luar scope 404.
Komponen baru `x-ui.tree` (pola disclosure, tombol dan tautan 44 px).

## Yang perlu dijalankan di lokal
```bash
php artisan migrate
php artisan db:seed      # OrgSeeder: 4 kelompok layanan + workflow persetujuan awal; permission ORG.view
```
