# Rencana migrasi data

Data client belum diterima, jadi belum ada migrasi yang dijalankan. Dokumen ini urutan dan syaratnya.

## Alat impor
| Data | Cara masuk saat ini |
|---|---|
| Karyawan | Impor CSV (`/people/employees/import`, pratinjau lalu terapkan) |
| Jadwal shift | Impor CSV (`/schedules/import`) |
| Absensi historis | Impor CSV (`/attendance/import`) |
| Parameter konfigurasi | Impor (`/settings/import`) |
| Organisasi, klien, proyek, site, kuota, penempatan | Entri manual lewat halaman; **belum ada impor** |
| Saldo cuti, struktur gaji, profil pajak, kepesertaan benefit, kontrak berjalan, tiket lama, aset, sertifikat, tarif jasa | Entri manual; **belum ada impor** |

Impor massal tambahan dibuat sesudah format data client diketahui.

## Urutan
1. Parameter dan keputusan DEC yang sudah dijawab.
2. Unit dan jabatan → klien → proyek, kuota → wilayah, site.
3. Karyawan (satu ID per orang; periksa duplikat NIK) → akun → penempatan.
4. Shift dan jadwal → absensi historis bila diperlukan.
5. Saldo cuti, struktur gaji, pajak, benefit.
6. Role dan penugasan (dua orang: pembuat dan peninjau).

## Rekonsiliasi (wajib sebelum go-live)
- Jumlah karyawan aktif per unit dan site sama dengan sumber (cek lewat `/reports`).
- Nol NIK ganda; setiap karyawan aktif punya unit, jabatan, dan penempatan atau alasan.
- Saldo cuti dan total gaji bulan contoh sama dengan sumber; parallel run payroll minimal satu periode (DEC-04).
- Setiap selisih dicatat beserta keputusan pemiliknya.

## Cutover dan pemulihan
Bekukan perubahan di sistem lama → cadangkan database dan berkas privat → impor → rekonsiliasi → tanda tangan client. Bila gagal: pulihkan cadangan dan tetap memakai sistem lama. Latih sekali di database terpisah sebelum hari cutover.

## Sebelum produksi
Jadwalkan `php artisan schedule:run` (tiap menit; termasuk `off:apply`, `trn:remind`, `hlp:escalate`, `rpt:prune`) dan pekerja antrean `queue:work` (ekspor laporan, notifikasi). `upload_max_filesize` minimal 6M. Isi `public/brand/` dengan logo resmi. Pastikan tidak ada akun uji (`uji.*`) maupun akun `DevAccountSeeder` (`*@sms-hris.test`) di database produksi, dan role diaktifkan lewat reviu dua orang.

Akun dev: `php artisan db:seed --class=DevAccountSeeder` membuat satu akun per role (`superadmin`, `hr`, `payroll`, `karyawan`, dan seterusnya; daftar di `database/seeders/DevAccountSeeder.php`), password `123`. Hanya berjalan di environment `local`/`testing` dan tidak ikut `db:seed` biasa.

Data dummy dev: `php artisan db:seed --class=DemoDataSeeder` (ikut menjalankan `DevAccountSeeder`) membuat klien, proyek, site, tujuh karyawan (`karyawan`..`karyawan7`, password `123`) dengan riwayat absensi sejak tanggal 1 bulan lalu, jadwal 30 hari ke depan, dan contoh data tiap menu. `DEMO_LAT=.. DEMO_LNG=..` di depan perintah memindahkan titik site. Dijalankan lagi hanya memperpanjang jadwal. Datanya tercatat di audit dan tidak dirancang untuk dihapus satu per satu; jangan dijalankan di database yang akan dipakai go-live.
