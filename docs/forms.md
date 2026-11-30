# FRM: pembuat formulir laporan

Modul: `app/Modules/Form` (kode PRD `FRM`). Nilai yang belum diputuskan (DEC-03, DEC-08) ada di `docs/decisions.md`. **Tidak ada template bawaan.**

## Model
- `form_templates`: kode tetap dan status `draft | published | retired`. Dipensiunkan, tidak dihapus.
- `form_template_versions`: nama, keterangan, tanggal berlaku, catatan perubahan. Status `draft | published | discarded`; paling banyak satu draf per template. Versi terbit dan terbuang terkunci.
- `form_fields`: milik satu versi. `key` tetap antar versi; field baru tidak memakai ulang kunci lama. Jenis: teks, angka, pilihan, checklist, tanggal, foto.
- `form_assignments`: layanan, proyek, atau individu, bertanggal efektif.

## Alur
Draf (susun, urutkan, preview) → terbit (`FRM.publish`, tanggal berlaku tidak mundur dan tidak mendahului versi terbit, catatan wajib) → perubahan lewat draf versi baru → pensiun (mulai hari ini; draf dibuang).

- Field yang sudah pernah terbit tidak berganti jenis; hapus lalu tambah field baru.
- Wajib pada checklist berarti minimal satu dicentang. Field foto wajib memerlukan minimal 1 foto; field opsional tidak punya minimum.
- Penugasan hanya untuk template terbit, sejak hari ini atau nanti, tanpa periode bertumpang tindih pada sasaran yang sama. Yang berjalan diakhiri (hari terakhir mulai hari ini); yang belum mulai dibatalkan.

## Dipakai modul berikutnya
| Modul | Cara |
|---|---|
| WRK | `FormResolver::for($employee, $tanggal)` memberi template, versi, dan tingkat yang berlaku. Laporan **menyimpan `version_id`**. `AnswerValidator::validate($fields, $isian, $jumlahFoto, $lengkap)` memeriksa draf (`false`) dan kirim (`true`) |
| KPI | merujuk field lewat `key`, yang sama antar versi |

Urutan prioritas: penugasan individu, lalu proyek, lalu layanan; semua template pada tingkat yang menang berlaku. Template tanpa versi berlaku atau sudah pensiun dilewati.

## Akses
| Tindakan | Izin |
|---|---|
| Lihat template | `FRM.view` |
| Susun draf (scope company) | `FRM.configure` |
| Terbit dan pensiun (scope company) | `FRM.publish`, tanpa wajib orang kedua |
| Tugaskan per layanan (scope company), proyek, atau karyawan (scope masing-masing) | `FRM.assign` |

Daftar penugasan mengikuti scope `FRM.view`; penugasan per layanan hanya terlihat pada scope company.
Matriks awal: Performance Admin (lihat, susun, tugaskan), Operations Manager (lihat, terbitkan), HR Manager dan Super Admin (lihat). `FRM.publish` termasuk izin kritis, sehingga penugasan role Operations Manager kini memerlukan persetujuan orang kedua.

## UI
`/form-templates`, `/form-templates/applicable`, `/form-templates/{id}`, preview per versi. Hanya portal Management.

## Belum dikerjakan
- Pengisian laporan dan unggah foto, batas jenis dan ukuran berkas (WRK).
- Frekuensi pelaporan (DEC-03), sumber nilai KPI.
- Field bersyarat atau berumus, tanda tangan, impor atau ekspor template, seret-lepas urutan.
- UAT-FRM penuh ("laporan v1 tetap terbaca") diuji di WRK; di sini dibuktikan versi dan field terbit tidak berubah.

## Yang perlu dijalankan
```bash
php artisan migrate
php artisan db:seed      # permission FRM.view/publish, domain audit "form"
npm run build
```
Role yang sudah diaktifkan atau diubah manual tidak ditimpa seeder: tambahkan izin `FRM.*` lewat halaman role.
