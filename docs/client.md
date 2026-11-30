# CLI: manajemen klien

Modul: `app/Modules/Client` (kode PRD `CLI`). Nilai yang belum diputuskan (DEC-01) ada di `docs/decisions.md`.

## Model
- `clients`: kode unik (tidak berubah), nama, alamat, status `draft | active | inactive`. Tidak ada hapus dan tidak ada rute DELETE; histori proyek tetap tampil.
- `client_contacts`: kontak klien, tepat satu PIC utama aktif; dinonaktifkan, tidak dihapus. `client_status_history`: riwayat status append-only (siapa, kapan, alasan, jalur biasa/override).
- `client_close_requests`: permintaan penutupan paksa (override resmi) dengan snapshot proyek aktif, lewat approval APR (`cli.closure`, tahap `CLI.review`).

## Alur
Draft → (`ActivateClient`, butuh PIC utama aktif) Active → (`DeactivateClient`, alasan wajib) Inactive; Inactive → Active lagi dengan alasan.
- Klien dengan proyek aktif TIDAK dinonaktifkan lewat jalur biasa: ditolak dengan nama proyek. Jalurnya: selesaikan proyek, atau `RequestClosureOverride` (alasan wajib; hanya bila memang ada proyek aktif) yang
  harus disetujui orang lain. Saat disetujui klien harus masih Active; proyek tidak ikut ditutup atau dihapus.
- `ClientGate::assertCanReceiveProjects()` dipanggil PRO sebelum membuat/memindahkan proyek: klien non-Active ditolak (UAT-CLI).

## Integrasi (diisi modul yang dibangun kemudian)
`ClientIntegrations` (singleton): `registerProjects(fn (int $clientId): list<array{id, name}>)` (proyek aktif, dipakai pemeriksaan penutupan dan dampak), `registerSummary('projects_active'|'employees_placed', fn)`,
`registerScope(fn $attributes, fn $clientIds)` (scope proyek/wilayah). Tanpa penyedia, ringkasan tampil "belum tersedia" (bukan nol) dan klien hanya terlihat oleh scope company.
- CLI-004: daftar proyek dan angka ringkasan dibatasi jangkauan pengguna (`ClientScope::reach`, `registerProjectsUsingSites`, `registerRegionSites`); aturan penutupan menghitung semua proyek berjalan.
DOC: pemilik `client`, kategori `agreement` (perjanjian kerja sama); unggah dari tab Dokumen dengan pemilik diturunkan di server.

## UI
`/clients` (direktori + filter kode/nama/PIC/status), `/clients/{id}` (tab Profil, Kontak, Dokumen, Ringkasan). Dialog dampak sebelum nonaktif atau override.

## Yang perlu dijalankan di lokal
```bash
php artisan migrate
php artisan db:seed      # ClientSeeder: workflow override; permission CLI.view
```
