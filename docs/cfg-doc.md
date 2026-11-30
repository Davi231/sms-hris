# CFG dan DOC: cara kerja dan cara pakai

Modul: `app/Modules/Config` (CFG) dan `app/Modules/Document` (DOC). Nilai yang belum diputuskan client ada di `docs/decisions.md`.

## CFG: konfigurasi berversi
**Membaca** (satu tempat): `app(Parameters::class)->get('auth.login.max_attempts', $tanggal = null)`. Hanya versi **Approved** yang efektif pada tanggal itu
yang terbaca (tanggal efektif terbaru, lalu versi tertinggi); selain itu nilai bawaan aman. `versionOn($key, $tanggal)` mengembalikan baris versinya:
simpan `id`/versi itu pada transaksi yang memakainya (snapshot, aturan 3 dan 8). Kunci tidak dikenal ditolak.

**Mendaftarkan parameter modul**: `Parameters::register(['modul.kunci' => ['value' => 10, 'dec' => 'DEC-08', 'note' => '...', 'min' => 1, 'max' => 20, 'critical' => false]])`
dari service provider modul (lihat `DocumentServiceProvider`). Tipe: `bool`, `int`, `string`, `int_list`, `int_nullable`, `string_list` (diturunkan dari nilai
bawaan, eksplisit bila `null`). Label dan dampak di `lang/{id,en}/cfg.php` (`params.<kunci>`), penanda `TODO-DEC-xx` tetap di tempat nilai dipakai.

**Alur** (WF-CFG): Draft → Validated → Approved; Effective dan Retired diturunkan dari tanggal dan versi berikutnya, jadi baris lama tidak pernah diubah.
- `SaveParameterDraft` (CFG.configure): satu versi terbuka per kunci; menyimpan ulang mengembalikan ke Draft.
- `ValidateParameter` (CFG.configure): tipe/rentang, tanggal efektif tidak di masa lalu, tidak bentrok dengan versi Approved bertanggal sama.
- `PublishParameter` (CFG.publish): parameter `critical` wajib disetujui orang selain pengubah terakhir; semua pemeriksaan diulang saat approve.
- `ReturnParameter` (CFG.publish): Validated → Draft dengan alasan.
- `RollbackParameter` (CFG.configure): versi BARU berisi nilai versi lama yang pernah Approved; melewati alur yang sama.
- `PreviewParameterImport` / `ApplyParameterImport`: JSON atau CSV (maks 256 KB, 200 baris), preview per baris, semua-atau-tidak-sama-sekali, hasilnya draf.
  Berkas dibaca di memori, tidak disimpan; setiap baris diperiksa ulang saat diterapkan.
Setiap aksi Idempotent dan diaudit kritis (nilai sebelum/sesudah di metadata `config.approved`). UI: `/settings` (daftar + filter "nilai sementara DEC"),
`/settings/parameters/{kunci}` (riwayat, editor, aksi), `/settings/import`.

## DOC: dokumen privat
- **Penyimpanan**: disk `documents` (`DOCUMENTS_ROOT` bila perlu), privat, tanpa `url`/`serve`; nama objek acak, nama asli hanya di DB (disanitasi). Guard 8 menjaga ini.
- **Validasi** (`UploadValidator`): ukuran (`doc.max_size_kb`), ekstensi per kategori (`doc.extensions.*`, dibatasi `SAFE_EXTENSIONS`), tanpa ekstensi ganda atau berbahaya,
  MIME hasil deteksi ISI harus cocok dengan ekstensi.
- **Pemindaian**: `MalwareScanner` (antarmuka). Implementasi sementara `BuiltinHeuristicScanner` (TODO-DEC-08) adalah heuristik, BUKAN antivirus. Alur: Quarantine → Available/Rejected;
  gagal memindai = tetap Quarantine; `documents:scan-pending` (terjadwal tiap 10 menit) memindai ulang. Berkas ditolak: byte dihapus, metadata dan hash disimpan, pengunggah diberi tahu.
  Gambar dan PDF hanya diperiksa terhadap `<?php` dan `<script` (2026-11-30): penanda pendek `<%` dan `<?=` muncul kebetulan di data biner sehingga foto ponsel selalu ditolak.
- **Akses**: `documents.access` memeriksa izin (DOC.view untuk pratinjau, DOC.download untuk unduh) dan scope, lalu mengarahkan ke tautan bertanda tangan berumur pendek
  (`doc.link_ttl_seconds`) yang terikat pengguna. `documents.file` memeriksa ULANG (login, pemilik tautan, izin, scope, status) dan menulis audit kritis SEBELUM mengirim berkas;
  audit gagal = tidak ada berkas (503). Tautan kedaluwarsa meminta otorisasi ulang. Pratinjau inline hanya pdf/jpg/png.
- **Versi**: versi baru menjadikan versi lama Superseded setelah versi baru bersih; `FinalizeDocument` (dipakai CTR) membuat versi final tidak dapat diubah, ditimpa, atau dihapus.
- **Retensi/penghapusan**: tidak ada hard delete. `ArchiveDocument` menyembunyikan dari daftar aktif; `doc.retention_months` hanya mengisi tanggal retensi dokumen baru.
  Tidak ada job penghapusan sampai kebijakan hukum diputuskan.
- **Pemilik dokumen**: modul domain mendaftarkan jenisnya (`DocumentOwners::register('employee')`) dan mengunggah lewat `UploadDocument` dengan atribut scope (unit/region/project/site/owner_user_id).
  Daftar `/documents` hanya menerjemahkan scope company/unit/region/project/site/own; scope lain tidak menghasilkan baris (default deny), unduhan tetap diputuskan per objek.

## Yang perlu dijalankan di lokal
```bash
php artisan migrate      # system_parameters (kolom status), documents, document_versions
php artisan db:seed      # permission CFG.view dan DOC.archive; HR General mendapat DOC.view/download/archive
```
