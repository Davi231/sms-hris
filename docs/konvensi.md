# Konvensi bersama (berlaku untuk modul berikutnya)

Ditetapkan saat gerbang akhir Fase 1 (2026-11-26). Yang dijaga otomatis ditandai **guard**.

## Tanggal "hari ini" — guard `BusinessDateGuardTest`
- Data tingkat perusahaan: `App\Support\Time\BusinessDate::today()` (teks) atau `::now()` (Carbon pukul 00:00, sebanding kolom `date`). Zona usaha = `config('hris.business_timezone')`, bawaan **Asia/Jakarta** (TODO-DEC-02).
- Data milik site: `Site::today()` atau `now($timezone)`.
- Stempel waktu tetap `now()` (disimpan UTC).
- Di test, pakai `BusinessDate` untuk "hari ini", agar tidak gagal pukul 00.00–07.00 WIB.

## Tampilan tanggal — guard `DateFormatGuardTest`
- Tampilan dan pesan: `App\Support\Locale\DateText::date() / dateTime() / precise() / value()`. Mengikuti locale; waktu diberi label zona (WIB/WITA/WIT).
- Nilai `<input type="date">` tetap `toDateString()`.

## Konflik simpan (UX-14) — `tests/Feature/StaleEditTest.php`
Setiap formulir yang **mengubah** data yang sudah ada:
1. Formulir membawa `<input type="hidden" name="version" value="{{ RecordVersion::of($record) }}">` (untuk data berversi: seluruh kumpulan versinya).
2. Controller membaca `$this->expectedVersion($request)` (trait `RespondsWithFeedback`) setelah pemeriksaan izin.
3. Action memanggil `RecordVersion::assert($expected, $barisTerkunci)` di dalam transaksi, setelah row lock.
4. **Tambahkan kasusnya ke dataset `StaleEditTest`** (tidak terdeteksi otomatis).

Konflik mengembalikan pengguna ke halaman dengan data terbaru, tanpa isian lama.

## State UI
- Memuat: `resources/js/busy-forms.js` berlaku otomatis untuk formulir biasa. Formulir yang mengunduh berkas diberi `data-no-busy`.
- Galat server: `resources/views/errors/500.blade.php` menampilkan ID referensi yang sama dengan log (`context.reference`).

## Angka di bawah scope
Daftar **dan angka gabungan** mengikuti scope pengguna. Aturan bisnis (mis. penutupan klien) tetap menghitung seluruh data, tanpa menyebut yang di luar scope.

## Konkurensi dan penguncian — `composer test:concurrency`
Ditetapkan 2026-11-29 (gerbang akhir Fase 2). Koneksi MySQL/MariaDB memakai **READ COMMITTED** (`config/database.php`, **guard** `TransactionIsolationGuardTest`): tidak ada penguncian celah, jadi pemeriksaan "belum ada" tidak menahan penyimpanan lain dengan sendirinya. Server produksi harus memakai binlog format `ROW` (bawaan MySQL 8).

Aturan untuk setiap Action:
1. **Kunci baris induk dulu** (karyawan, proyek, site, unit, jabatan, pengguna yang diatur), baru periksa dan simpan. Pemeriksaan sesudah kunci cukup dengan baca biasa.
2. Tidak ada baris induk (mis. data tingkat perusahaan)? Jaga dengan **indeks unik** (`active_key`, nomor versi) dan ubah `UniqueConstraintViolationException` menjadi pesan validasi.
3. **Urutan kunci sama di semua jalur** transaksi yang sama, termasuk listener persetujuan: induk → anak. Menulis baris yang merujuk induk (kunci asing) juga mengunci induk.
4. Mengunci baris anak yang statusnya diubah persetujuan: pakai `App\Support\Concerns\LockRows::byKey()`, bukan `where(...)->lockForUpdate()` lewat indeks sekunder.
5. Jangan `INSERT IGNORE` pada baris yang sudah ada lalu menguncinya.
6. **Tambahkan skenario** di `tests/Concurrency/Scenarios/` untuk setiap aksi baru yang berebut data: dua pengajuan, ajukan vs simpan, setujui vs simpan.

`composer test:concurrency` (atau `php tests/Concurrency/run.php <putaran> "<nama>"`) membuat database MySQL sementara, menjalankan dua proses bersamaan per skenario, lalu menghapus database itu. Uji penuh memakan waktu lama; di macOS jalankan `caffeinate -i composer test:concurrency` agar mesin tidak tidur (tidur di tengah uji muncul sebagai *lock wait timeout*). Test Pest (SQLite) tidak dapat menangkap deadlock atau balapan data, jadi jalankan ini sebelum menutup gerbang fase.
