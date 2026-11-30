# ATT: absensi

Modul: `app/Modules/Attendance` (kode PRD `ATT`). Nilai yang belum diputuskan (DEC-02, DEC-08) ada di `docs/decisions.md`.

## Model
- `attendance_records`: satu catatan per karyawan per tanggal kerja, terikat pada versi jadwal terbit (`shift_entry_id`) dan menyalin jam jadwalnya. State `open | complete | validated | rejected`; `exceptions` + `needs_review`.
- `attendance_events`: bukti tiap clock (waktu, koordinat, akurasi, jarak, radius, foto). Append-only.
- `attendance_corrections`: permintaan koreksi + bukti. `attendance_policies`: selfie per site, berversi.

Status tampilan dihitung dari jadwal (`AttendanceStatus`): libur, terjadwal, belum clock in, sedang bekerja, hadir, terlambat, tidak lengkap, belum ada catatan, ditolak.

## Alur
Clock in → `open` → clock out → `complete` → ditinjau (`ReviewAttendance`) → `validated` atau `rejected`.

- Waktu selalu waktu server. Kunci yang sama atau clock kedua tidak menambah catatan.
- Tanpa shift terbit atau tanpa lokasi: ditolak (dicatat di audit tanpa koordinat), diarahkan ke koreksi.
- Di luar radius (atau akurasi di atas batas bila diatur): tercatat sebagai exception, atau ditolak bila `att.outside_radius = reject`. Mode lokasi `mobile`: direkam tanpa cek radius.
- Shift malam: clock out keesokan hari tetap pada tanggal shift dimulai. Shift lama yang sudah selesai dan lupa di-clock out tidak menghalangi shift berikutnya.
- Koreksi: jenis approval `att.correction` (`ATT.review`, bukan pengaju, dan bukan pemilik absensi). Berlaku hanya bila ada shift terbit pada tanggal itu.
- Peninjau tidak meninjau absensinya sendiri.

## Privasi
Selfie dan bukti di disk privat `attendance`; gambar disandi ulang (metadata termasuk koordinat terbuang). Dibuka lewat tautan bertanda tangan 5 menit, dengan izin, dan tiap pembukaan diaudit. Ekspor tidak memuat lokasi atau foto. Lokasi hanya diambil di formulir clock.

## Dipakai modul berikutnya
| Modul | Cara memakai |
|---|---|
| LEV (selesai) | hari cuti lewat `AttendanceIntegrations::registerLeave` (lihat `docs/leave.md`) |
| OVT (selesai) | jam aktual dari `attendance_records` dikurangi jam shift pada catatan itu (lihat `docs/overtime.md`) |
| PAY | hanya state `validated` yang masuk snapshot cut-off (H.3); penguncian periode belum ada |
| KPI, DASH | `RecapReader` (dibatasi scope); data hilang = "belum tersedia", bukan nol |

## Akses
| Tindakan | Izin |
|---|---|
| Clock, riwayat, koreksi sendiri | `ATT.submit` / `ATT.view` scope `own` (portal Employee) |
| Lihat, rekap | `ATT.view` |
| Validasi, tolak, setujui koreksi | `ATT.review` |
| Koreksi atas nama orang lain | `ATT.correct` atau `ATT.manage` |
| Kebijakan site | `ATT.configure` atau `ATT.manage` |
| Impor | `ATT.import` atau `ATT.manage` |
| Ekspor | `ATT.export` (Attendance Admin) |

Scope: company, proyek, site, wilayah. Scope bawahan belum berlaku (default deny).

## UI
Employee: `/employee/attendance` (clock, riwayat 14 hari), `/employee/attendance/correction`, kartu di beranda. Management: `/attendance` (harian + tinjau), `/attendance/records/{id}`, `/attendance/recap` + ekspor CSV, `/attendance/corrections`, `/attendance/import`, `/attendance/policies`.

## Belum dikerjakan
- Lembur, potongan keterlambatan, absensi offline.
- Penghapusan otomatis foto (retensi belum diputuskan).
- Ringkasan ke atasan atau pengingat clock in.
- Pengecilan foto di perangkat sebelum diunggah.

## Yang perlu dijalankan
```bash
php artisan migrate
php artisan db:seed      # permission ATT.view/export, domain audit "attendance", workflow att.correction
npm run build            # memuat resources/js/attendance-clock.js
```
- **PHP:** `upload_max_filesize` minimal `6M` dan `post_max_size` minimal `8M`; bawaan `2M` menolak banyak foto ponsel.
- **HTTPS:** browser ponsel hanya memberi lokasi pada sambungan aman (atau `localhost`).
- Role yang sudah diaktifkan atau diubah manual tidak ditimpa seeder: tambahkan izin `ATT.*` lewat halaman role.
