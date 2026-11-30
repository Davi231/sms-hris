# PRO: manajemen proyek

Modul: `app/Modules/Project` (kode PRD `PRO`). Nilai yang belum diputuskan (DEC-01) ada di `docs/decisions.md`.

## Model
- `service_types`: master 19 jenis layanan dalam 4 kelompok (facility, security, support, agency); dinonaktifkan, tidak dihapus.
- `projects`: kode unik (tidak berubah), klien, layanan, periode, PIC internal; status `draft | in_review | returned | rejected | cancelled | active | closing | closed`. Tidak ada rute DELETE.
- `project_sites`: tautan proyek-site (satu proyek banyak site, satu site banyak proyek); melepas = menonaktifkan.
- `project_quotas`: versi kuota per jabatan (+ site opsional) bertanggal efektif, disahkan lewat approval. `project_changes`: riwayat append-only.

## Alur
Draft → `SubmitProject` (approval `pro.project`, orang kedua) → Active → `StartClosing` (alasan) → Closing → `CloseProject` → Closed.
- UAT-CLI: proyek hanya untuk klien Active (diperiksa saat simpan, ajukan, dan disetujui).
- UAT-PRO: `ProjectGate::assertCanReceiveAssignments($project, $tanggal)` hanya meloloskan proyek Active dalam periodenya.
- EX-PRO: penutupan menampilkan penghalang per jenis; ada penghalang = ditolak. Jenis tanpa penyedia = "belum tersedia" dan perlu pengakuan eksplisit.

## Titik sambung untuk modul berikutnya
| Modul | Yang harus dilakukan |
|---|---|
| SITE (selesai) | direktori site, foreign key `site_id`, filter site di daftar proyek, scope wilayah klien: lihat `docs/site.md` |
| ASN (selesai) | memakai `ProjectGate`; penghalang penutupan, pencegah lepas site dan pemendekan periode: lihat `docs/assignment.md` |
| MAN (selesai) | pemenuhan dari `QuotaReader`; penghalang permintaan terbuka; kuota semua-site vs per-site tidak dicampur: lihat `docs/manpower.md` |
| Modul transaksi | `registerBlockers('open_transactions', ...)` |

Sudah terhubung: CLI (proyek berjalan menghalangi penutupan klien, ringkasan, scope proyek), ORG (jabatan yang dipakai kuota tidak dapat dinonaktifkan), APR, AUD.

## UI
`/projects` (filter cari, klien, layanan, status, tanggal berjalan; kebutuhan tenaga per proyek) dan `/projects/{id}` (tab Profil, Kebutuhan tenaga, Site, Riwayat). Filter site memuat site yang tertaut pada proyek yang boleh dilihat.

## Izin
`PRO.view` (lihat), `PRO.manage` (buat/ubah/ajukan/tutup/site/kuota), `PRO.review` (menyetujui). Scope proyek membatasi daftar dan objek (di luar scope = 404); membuat proyek baru butuh scope company.

## Yang perlu dijalankan di lokal
```bash
php artisan migrate
php artisan db:seed      # ProjectSeeder: 19 jenis layanan + workflow persetujuan awal; permission PRO.view
```
Role yang sudah diaktifkan atau diubah manual tidak ditimpa seeder: tambahkan `PRO.view` lewat halaman role bila perlu.
