# CLAUDE.md — SMS HRIS (Laravel)

## Konteks

Membangun SMS HRIS untuk client PT Sadawira Multi Solusi (perusahaan outsourcing: Facility, Security, Support, Agency; 19 jenis layanan). Pengembang tunggal. Sumber kebenaran fungsional adalah `prd.md` di root repo (PRD V1.3, 40 modul, 169 subfitur). Prompt kerja ada di `prompts.md`.

Tiga portal dalam satu aplikasi: **Management** (desktop responsive), **Employee** (mobile-first), **Career** (publik + akun pelamar). Client Portal (CPT) dan Billing (BIL) berstatus P2, dibangun belakangan.

Alur utama yang harus tercermin di kode: permintaan tenaga → lowongan → lamaran → seleksi → hiring → kontrak → onboarding → penempatan → shift/absensi + laporan → KPI → payroll/tax → pembayaran + slip. Helpdesk berjalan paralel.

## Stack dan struktur

- Laravel 12, PHP 8.3, MySQL 8, Livewire 3 + Tailwind (satu stack untuk tiga portal), Pest, queue berbasis database.
- Storage privat dengan URL berumur pendek untuk foto, CV, dokumen. Tidak ada tautan publik.
- Modular monolith: `app/Modules/<NamaModul>/` berisi `Models`, `Actions`, `Policies`, `Livewire`, `Http`, `Database` (migrasi/seeder), `Tests`. Satu modul PRD = satu folder (contoh `app/Modules/Payroll`, kode PRD `PAY`).
- Kode lintas modul di `app/Support/`: `Approval`, `Audit`, `Notification`, `Concerns` (`HasEffectiveDating`, `Lockable`, `Idempotent`), `Scope`.
- Logika bisnis di `Actions` (satu kelas satu aksi). Controller/Livewire tipis. Tidak ada logika bisnis di Blade.
- Penamaan: kelas, kode, dan kunci terjemahan dalam bahasa Inggris; dokumentasi dalam bahasa Indonesia. Teks UI dwibahasa (lihat bagian Bahasa).

## Perintah

- Test: `./vendor/bin/pest` (satu modul: `./vendor/bin/pest app/Modules/<Modul>`)
- Uji bersamaan di MySQL: `composer test:concurrency` (database sementara; wajib sebelum gerbang fase; aturan penguncian di `docs/konvensi.md`)
- Format: `./vendor/bin/pint`
- Migrasi: `php artisan migrate` (fresh dev: `php artisan migrate:fresh --seed`)
- Dev: `composer dev` atau `php artisan serve` + `npm run dev`

## Aturan lintas modul (wajib, dari PRD bagian C, F, L)

1. **Default deny.** Setiap baca, ubah, ekspor, dan unduh dicek di server: permission `modul.aksi` (mis. `PAY.calculate` dan `PAY.approve` terpisah) → scope yang menempel pada grant itu (wilayah/proyek/site/bawahan) → field → status workflow. Menu tersembunyi bukan otorisasi. Jangan menggabungkan aksi role A dengan scope role B. Objek di luar scope: 404; tanpa izin: 403.
2. **Satu ID employee** per orang. Mutasi menutup assignment lama dan membuat yang baru, bukan profil baru. Konversi kandidat → employee idempotent dan duplikat diperiksa.
3. **Effective dating.** Shift, lokasi, struktur gaji, kebijakan, atasan punya tanggal mulai/akhir. Transaksi historis memakai versi yang berlaku saat kejadian.
4. **Tidak ada self-approval:** pembuat transaksi tidak menyetujui transaksinya sendiri untuk proses kritis. Approval menyimpan snapshot workflow, aktor, waktu, keputusan, alasan.
5. **Status approval bersama:** Draft → Submitted → In Review → Approved / Rejected / Returned; Returned → Draft → Submitted; Cancelled hanya oleh pihak berwenang sebelum titik final; keputusan final dikoreksi lewat transaksi baru atau reversal. Dua approver bersamaan tidak boleh menghasilkan keputusan ganda.
6. **Konsistensi:** setiap aksi yang mengubah status final atau uang memakai kunci idempotensi; perubahan status atomik (transaksi DB, row lock).
7. **Waktu:** simpan waktu absolut dan zona site. WIB/WITA/WIT mengikuti lokasi kerja, bukan perangkat. Tanggal kerja shift malam mengikuti jadwal yang dimulai.
8. **Penguncian:** data periode payroll terkunci tidak diedit langsung; koreksi lewat adjustment atau pembukaan ulang terkendali. Payroll dan kontrak final memakai snapshot. Dokumen kontrak final immutable.
9. **Tidak ada hard delete** pada master yang sudah dirujuk (employee, klien, proyek, site, jabatan, unit, template): nonaktifkan. Histori transaksi tidak dihapus.
10. **Privasi:** foto dan dokumen privat, akses diaudit, lokasi GPS hanya saat absensi, NIK dan rekening dimasking di daftar, ekspor dan unduh punya permission terpisah dari view. Notifikasi tidak memuat nominal atau dokumen sensitif. Kegagalan notifikasi tidak membatalkan transaksi.
11. **Audit:** aksi kritis (gaji, role, approval, ekspor, unduh dokumen sensitif) tercatat append-only dengan aktor, waktu, scope, versi. Kegagalan audit pada transaksi kritis memblokir commit.
12. **Aturan domain khusus:** KPI tidak otomatis memotong gaji; hanya insentif yang dikonfigurasi dan approved masuk payroll. Data hilang ditandai belum tersedia, bukan nol. Pelamar dipisahkan dari employee aktif. Super Admin mengelola konfigurasi, bukan otomatis pembaca gaji atau keluhan rahasia.

## Keputusan terbuka (DEC)

Seluruh DEC-01..09 (PRD bagian I.3) dan butir N.2 berstatus **OPEN**: struktur organisasi, aturan absensi/shift, template laporan/KPI, formula payroll/pajak/BPJS/THR, tahap seleksi, template kontrak, SLA helpdesk, role matrix, scope P1/P2.

Aturan:
- **Jangan mengarang** formula, tarif, toleransi, radius, SLA, atau aturan legal yang belum diputuskan.
- Letakkan nilai itu di parameter berversi dan bertanggal efektif (tabel konfigurasi, bukan hardcode), dengan nilai default aman, dan beri komentar `TODO-DEC-xx` di tempat nilai dipakai.
- Catat setiap TODO-DEC baru di `docs/decisions.md` (buat file jika belum ada): ID DEC, modul, file, nilai sementara.
- Saat client memutuskan, ubah parameter, hapus komentar `TODO-DEC-xx`, dan catat jawaban dan tanggalnya.
- Jika ragu apakah sesuatu sudah diputuskan, anggap belum dan tanyakan.

Peta modul → DEC penghambat: AUTH, RBAC, AUD, CFG → DEC-08; EMP, ORG, CLI, PRO, SITE, ASN, MAN → DEC-01; SHF, ATT, LEV, OVT → DEC-02; FRM, WRK, KPI, PER → DEC-03; PAY, TAX, BEN, REI → DEC-04; CAR, ATS, ASM, ONB → DEC-05; CTR → DEC-06; HLP → DEC-07; CPT, BIL, OFF, TRN, AST → DEC-09; tanpa penghambat: APR, NTF, DOC, DASH, RPT, ESS.

## Keputusan pengguna yang menyimpang dari PRD

Bagian ini mencatat keputusan pemilik proyek yang berbeda dari `prd.md`. Ikuti bagian ini, bukan PRD, untuk hal yang disebut. Setiap butir juga dicatat di `docs/decisions.md` dan perlu dikonfirmasi ke client (terkait DEC-08).

- **Login sederhana (2026-11-25).** Tidak ada verifikasi email dan tidak ada alur aktivasi lewat token (AUTH-001 versi PRD). Akun karyawan dibuat oleh admin/HR; identitasnya sudah diverifikasi lewat proses EMP/onboarding. Login memakai email atau username + password, dengan "Ingat saya". Status akun hanya **Active / Inactive**. Akun Inactive ditolak saat login dan sesinya langsung dicabut (sesi, remember token, token API). Reset password dilakukan admin berwenang (password sementara, wajib diganti saat login berikutnya), bukan lewat tautan email. MFA admin (AUTH-004) tetap ada di kode tetapi di belakang parameter CFG `auth.admin_mfa_required`, default **false**. Pelamar Career mendaftar dengan cara sederhana yang sama (tanpa verifikasi email) dengan pembatasan percobaan dan honeypot.
- Yang tetap berlaku: password di-hash, pembatasan percobaan login, pesan error generik (tidak membocorkan apakah akun ada atau nonaktif), audit login, pencabutan sesi saat akun dinonaktifkan atau password direset, dan status akun terpisah dari status kerja employee (offboarding menonaktifkan akun).
- **LEV dan OVT naik ke P0 (2026-11-27).** PRD bagian B menandainya P1 dan membolehkan P0 bila menjadi input payroll. Keduanya wajib dalam rilis inti: Definition of Done dan release gate P0 (I.2) berlaku. Urutan Fase 2 tetap SHF → ATT → LEV → OVT. Perlu dikonfirmasi ke sponsor (DEC-09); nilai kebijakan cuti dan aturan lembur tetap OPEN (DEC-02, DEC-04).
- **Seluruh modul Fase 7 masuk rilis (2026-11-30).** OFF, REI, AST, TRN, CPT, BIL disetujui pemilik proyek (jawaban DEC-09), termasuk CPT dan BIL yang di PRD berstatus P2. Akibatnya ada portal keempat, **Client** (`/client`, izin `PORTAL.client`). Perlu dikonfirmasi ke sponsor.

- **Menu Panduan (2026-11-30).** Di luar menu PRD J, atas permintaan pemilik proyek: menu Panduan di Management, tautan di halaman Aktivitas (Employee) dan header portal Client; Career tidak. Teks ditulis di kode (`app/Modules/Guide`, `id` dan `en`), tanpa tabel; topik hanya tampil untuk menu yang boleh dibuka. Menu atau alur yang berubah harus ikut memperbarui panduannya (test memeriksa bahwa label yang dikutip masih ada). Perlu dikonfirmasi ke client.

- **Super Admin di database demo (2026-11-30).** Menyimpang dari aturan 12: `DemoDataSeeder` memberi Super Admin semua izin dan field (gaji, pajak, rekening, tiket rahasia). Berlaku hanya di database demo (`database/seeders/Demo/DemoSuperAdmin.php`); matriks role dan instalasi biasa tidak berubah. Jangan dibawa ke sistem operasional.

## Alur kerja per modul

1. **Baca** hanya bagian modul di `prd.md` (`grep -n "^## \[ID\]" prd.md`), ditambah bagian C, F, H.3, L yang relevan. Jangan memuat seluruh PRD.
2. **Ringkas** scope: subfitur, aktor, dependensi, DEC yang menyentuh modul, apa yang tidak dikerjakan.
3. **Rencana** singkat (migrasi, model, policy, Action, halaman, test) dan tunggu persetujuan sebelum menulis kode.
4. **Implementasi** kecil-kecil, satu subfitur per langkah. Jangan menambah fitur di luar PRD; usul perubahan dicatat sebagai catatan, bukan dikerjakan.
5. **Uji:** test untuk setiap subfitur dan UAT modul di `prd.md`, ditambah test akses negatif (role salah, scope site/proyek lain, field terlarang, URL/API langsung, unduh, ekspor).
6. **Laporkan:** apa selesai, apa tertahan DEC (dengan nilai sementara), apa di luar scope, dan perintah test yang dijalankan beserta hasilnya.

## Guard test (wajib ada sejak Fase 0, `tests/Guards/`)

1. Setiap rute pada portal Management/Employee dilindungi otorisasi (middleware `can:` atau policy); daftar putih hanya rute publik Career dan auth.
2. Model master yang dirujuk memakai `SoftDeletes` atau status nonaktif dan tidak punya rute DELETE.
3. `ApprovalEngine::approve()` oleh pembuat transaksi ditolak dan status tidak berubah.
4. Model/periode terkunci (`Lockable`) menolak `update()` langsung.
5. Template akses negatif (dataset role, scope, URL) diisi per modul.
6. Aksi `Idempotent` yang dipanggil dua kali dengan kunci sama menghasilkan satu efek.
7. Paritas terjemahan: setiap kunci di `lang/id` dan file bahasa modul ada di `en` dan sebaliknya; tidak ada kunci kosong.

Guard yang gagal dianggap defect kritis; jangan melonggarkannya agar test lulus.

## Definition of Done per modul

1. Semua subfitur modul diimplementasikan, atau dicatat tertahan DEC dengan nilai sementara.
2. Setiap acceptance criteria dan UAT modul punya test yang lulus, termasuk akses negatif.
3. Guard test lulus; aturan lintas modul di atas terpenuhi; semua teks UI baru lewat kunci terjemahan `id` dan `en`.
4. Aksi kritis tercatat di audit log; notifikasi tidak memuat data sensitif.
5. State UI standar ada: loading, empty (bedakan belum ada data dan filter tanpa hasil), validasi, error jaringan/server dengan reference ID, sukses dengan ID transaksi, forbidden/expired, conflict/locked. Portal Employee dan Career diperiksa di lebar 360 dan 390 px.
6. `./vendor/bin/pest` dan `./vendor/bin/pint` bersih; checklist Progress di bawah diperbarui.

## Bahasa (i18n)

Aplikasi dwibahasa **Indonesia (`id`, default) dan Inggris (`en`)**. Portal Management wajib punya pengalih bahasa; Employee dan Career memakai mekanisme yang sama dan dapat diaktifkan tanpa kerja ulang (terjemahan `en` untuk keduanya menyusul bila diperlukan, tetapi kuncinya tetap disiapkan).

- Tidak ada teks UI yang ditulis langsung di Blade/Livewire/Action: semua lewat `__('modul::file.key')` atau `@lang`. Berlaku untuk label, tombol, menu, placeholder, judul halaman, pesan validasi, pesan error, status, dan isi notifikasi.
- File bahasa per modul: `app/Modules/<Modul>/lang/{id,en}/<modul>.php`, didaftarkan lewat service provider modul dengan namespace (`loadTranslationsFrom`). Teks umum (tombol, status, navigasi) di `lang/{id,en}/common.php`. Pesan validasi dan auth bawaan Laravel memakai paket terjemahan resmi (`laravel-lang/lang`) untuk `id` dan `en`.
- Label enum/status berasal dari method `label()` pada enum yang memakai terjemahan, bukan string di tampilan.
- Penentuan locale lewat middleware `SetLocale`, urutan: preferensi pengguna (kolom `users.locale`, nullable) → session/cookie (untuk tamu dan halaman Career) → `config('app.locale')` (`id`). Pengalih bahasa di header menyimpan pilihan ke `users.locale` bila login. Fallback ke `id`.
- Format mengikuti locale: tanggal (Carbon), angka dan mata uang (`Number` helper). Jumlah rupiah tetap dalam IDR; yang berubah hanya format. Tanggal kerja dan zona waktu site tidak terpengaruh locale (lihat aturan waktu).
- Data yang diinput pengguna (nama, alamat, isi laporan, tiket) tidak diterjemahkan. Notifikasi dan email memakai locale penerima.
- Dokumen resmi (kontrak PKWT/PKWTT, slip gaji, surat) tetap berbahasa Indonesia sampai DEC-06 memutuskan lain; beri `TODO-DEC-06` bila ada kebutuhan versi Inggris.
- Teks di `prd.md` bahasa Indonesia; jangan menyalin kalimatnya mentah sebagai terjemahan `en`. Tulis terjemahan Inggris yang wajar, istilah HR umum (clock in, payroll, shift) dipertahankan.

## UI dan design system

Referensi visual, urut dari yang paling menentukan: (1) `docs/design/management-desktop.png` (tampilan panel Management), (2) `docs/design/employee-mobile.png` (tampilan portal Employee), (3) `docs/design/moodboard.png` (palet, tipografi, komponen, halaman login dan Career). Lihat gambar-gambar itu sebelum membuat atau mengubah tampilan. Bila (1) atau (2) berbeda dari (3), ikuti (1) atau (2). Bilah "Pilih Prototype View" di pojok kanan bawah screenshot hanyalah pengalih prototipe, **bukan bagian produk**. **Gambar menentukan tampilan (warna, tipografi, komponen, gaya kartu), bukan struktur menu**; struktur menu dan isi halaman mengikuti `prd.md` bagian J dan L. Jika keduanya bertentangan, PRD menang dan pertentangannya dilaporkan.

**Token warna** (definisikan sekali di tema Tailwind `@theme` di `resources/css/app.css`, jangan tulis hex di komponen):

| Token | Hex | Pakai untuk |
|---|---|---|
| `navy` | `#0B1F4D` | sidebar, header mobile, banner, teks utama |
| `royal` | `#164A96` | tombol primer, tautan, judul sekunder |
| `bright` | `#1E7BFF` | aksen interaktif besar (grafik, toggle, fokus, ikon aktif) |
| `soft` | `#5EB6FF` | grafik, dekorasi |
| `light` | `#EEF4FF` | latar tombol sekunder, chip, hover |
| `surface` | `#F5F8FF` | latar halaman |
| `accent` | `#FF8A00` | aksi utama yang menonjol (Clock In, CTA Career), progres |
| `accent-soft` | `#FFC166` | dekorasi, latar peringatan lembut |
| `success` | hijau ±`#52B788` (ambil dari cincin kehadiran di screenshot) | cincin kehadiran, tren naik, status berhasil |
| `violet` | ungu muda (ambil dari ikon "Proyek Aktif" di screenshot) | hanya untuk ubin ikon kartu statistik, bersama tint `bright`, `success`, `accent` |

**Kontras (target WCAG 2.2 AA, sudah dihitung):** teks putih di atas `accent` hanya 2.36:1 dan di atas `bright` 3.94:1, jadi **tidak boleh** untuk teks biasa. Tombol aksen memakai teks `navy` (6.75:1) atau latar lebih gelap `#C25E00` dengan teks putih tebal ≥ 14 pt; tombol primer memakai `royal` + putih (8.56:1). `bright` sebagai teks kecil di atas terang hanya 3.7:1, jadi pakai `royal` untuk teks tautan. Status tidak boleh hanya warna: selalu ada teks atau ikon.

**Tipografi:** Plus Jakarta Sans untuk judul, Inter untuk teks dan UI; dipasang lokal lewat paket `@fontsource` (tanpa CDN). Angka dan rupiah memakai tabular figures.

**Bentuk:** sudut membulat besar (kartu `rounded-2xl`, tombol dan input `rounded-xl`), bayangan lembut berlapis, banyak ruang putih, ikon garis (Heroicons outline via `blade-heroicons`). Gradasi navy→royal untuk banner dan header; bentuk gelombang `accent` sebagai dekorasi (CSS/SVG, bukan gambar).

**Komponen baku** (Blade/Livewire components di `resources/views/components/ui/`, dipakai semua modul; jangan membuat versi ganda): `button` (primer, aksen, sekunder; tombol primer dan aksen dapat berikon panah), `input`/`select`/`checkbox`/`radio`/`toggle`, `card`, `stat-card` (ikon, nilai, tren), `status-chip` (menunggu/disetujui/baru/ditolak, teks + warna), `progress`, `data-table` (search, filter, sort, pagination, jumlah hasil, reset), `empty-state`, `modal-confirm`, `page-header` (judul + breadcrumb), `chart-donut` dan `chart-line` (Chart.js), `attendance-ring`, `feature-tile`.

**Layout per portal:**
- **Management** (lihat `management-desktop.png`): sidebar navy selebar ±260 px: blok merek di atas (logo, "PT SADAWIRA MULTI SOLUSI" tebal putih, "SMS HRIS" kecil `accent`), garis pemisah, lalu daftar menu dengan ikon garis; item aktif berupa kapsul penuh lebar berlatar biru terang dan teks putih tebal. Di bawah 1024 px sidebar menjadi collapsible/drawer. Topbar putih: kolom pencarian bulat berlatar `surface` yang **placeholder-nya mengikuti menu aktif** ("Cari di menu Dashboard…"), lonceng dengan titik `accent` bila ada notifikasi belum dibaca, pengalih bahasa ID/EN, dan chip pengguna (avatar inisial berlatar `royal`, nama, role, panah). Konten berlatar `surface`. Dashboard: banner navy bergradasi ke `royal` dengan bentuk lingkaran besar di kanan (sapaan + satu kalimat), baris empat kartu statistik (label abu, angka besar `navy`, catatan kecil berwarna hijau/abu/`accent`, ubin ikon bertint di kanan), lalu kartu donat "Distribusi Tenaga Kerja" dengan legenda persentase dan kartu garis "Tren Kehadiran (7 Hari Terakhir)" dengan titik akhir dan pil nilai. Menu mengikuti PRD J dan hanya yang diizinkan, dengan gaya yang sama.
- **Employee (dikunci tampilan mobile, lihat `employee-mobile.png`):** portal ini selalu tampil sebagai aplikasi mobile, juga di layar lebar. Kontainer utama `max-w-[430px]` rata tengah, tinggi `min-h-dvh`, tanpa sidebar desktop; di layar ≥ 768 px latar sekelilingnya navy gelap dan aplikasi tampil seperti bingkai ponsel (sudut membulat, bayangan). Menu bawah mengambang berlatar putih dengan sudut atas membulat, `fixed` tetapi dibatasi lebar kontainer (bukan lebar layar), 4 item (Home, Activity, Inbox, Profil), item aktif biru dengan titik di bawahnya; beri ruang bawah agar konten tidak tertutup dan hormati safe-area. Isi Home: header navy bergradasi dengan lengkung besar di bawah (logo + merek, tombol lonceng bulat tembus pandang dengan titik `accent`, avatar inisial, "Halo, {nama}!", kelompok layanan - site); kartu putih tumpang tindih dengan header berisi cincin kehadiran `success` (persen di tengah), "Kehadiran Bulan Ini", jumlah hari kerja, shift hari ini, dan tombol **Clock In** `accent` berpanah di sudut kanan bawah kartu (harus tampil utuh, tidak terpotong); grid "Menu Utama" 4 kolom (ubin pertama aktif navy bergradasi, lainnya putih/`light`; 8 ubin, sisanya lewat "Lihat semua"); kartu "Jadwal Kerja" navy bergradasi dengan blok tanggal, chip shift `accent`, jam, dan nama site. Tidak ada scroll horizontal; target sentuh ≥ 44 px. PWA (pasang ke layar utama) hanya bila nanti diminta.
- **Logo:** screenshot memakai logo teks "sms" dalam pil putih, sedangkan moodboard memakai logo berbingkai merah. Logo resmi menunggu dari client; semua pemakaian lewat satu komponen `<x-ui.logo>` yang membaca `public/brand/`, sehingga penggantiannya satu file.
- **Career:** navbar putih (Beranda, Lowongan, Tentang Kami, Bantuan, tombol Masuk), hero navy dengan kolom pencarian dan tombol cari `accent`.
- **Login:** dua panel: dekorasi navy di kiri, formulir di kanan (logo, judul sambutan, email/username, password dengan tombol tampilkan, "Ingat saya", "Lupa password?", tombol Masuk). Pesan error tidak membocorkan apakah akun ada.

**Data pada moodboard hanyalah contoh** (angka 1.250 karyawan, 94,4%, nama orang). Jangan dipakai sebagai data atau seed. Kartu dan grafik menampilkan data nyata menurut scope; data belum tersedia ditampilkan "belum tersedia", bukan nol. Distribusi tenaga kerja memakai kelompok layanan (Facility, Security, Support, Agency) dan Internal.

**Aset dari client:** logo asli SMS (taruh di `public/brand/`), foto, dan ikon 3D/ilustrasi. Jangan menggambar ulang logo. Sampai aset ada, pakai placeholder bertanda `TODO-ASSET`.

**Aturan UI umum:** label eksplisit, validasi inline, ringkasan error. Target sentuh minimal 44×44 px di mobile. Aksi destruktif memakai dialog dengan nama objek, dampak, alasan; publish dan pembayaran memakai konfirmasi. Tanpa mode gelap (tidak ada di moodboard).

## Progress (perbarui setelah setiap modul/fase)

Urutan mengikuti roadmap PRD, ditambah Fase 0 untuk fondasi bersama. Centang modul saat Definition of Done terpenuhi.

- [x] Fase 0 Fondasi: AUTH, RBAC, APR, NTF, AUD, CFG, DOC (upload privat), guard test
- [x] Fase 1 Foundation: EMP, ORG, CLI, PRO, SITE, ASN, MAN
  - Gerbang diulang 2026-11-28: temuan 1–8 diperbaiki, nilai sementara tertahan DEC-01/02/08. Yang terbawa ke Fase 2 (ASN-003, SITE-004, EX-SITE) terpasang di SHF dan ATT. Belum diuji: penguncian bersamaan di MySQL, keyboard dan zoom 200% (UX-11). Berikutnya Fase 2: SHF, ATT, LEV, OVT. Konvensi bersama untuk modul baru: `docs/konvensi.md`. Detail: `docs/organization.md`, `docs/employee.md`, `docs/client.md`, `docs/project.md`, `docs/site.md`, `docs/assignment.md`, `docs/manpower.md`.
- [x] Fase 2 Workforce: SHF, ATT, LEV, OVT (LEV/OVT dinaikkan dari P1 ke P0 pada 2026-11-27, keputusan pemilik proyek; keduanya input payroll)
  - Selesai: SHF (2026-11-28; nilai sementara tertahan DEC-02/08; ASN-003 dan SITE-004 terhubung). Detail: `docs/shift.md`.
  - Selesai: ATT (2026-11-28; aturan absensi tertahan DEC-02; jalur koreksi GPS EX-SITE terpasang). Detail: `docs/attendance.md`.
  - Selesai: LEV (2026-11-28; kebijakan cuti tertahan DEC-02; belum ada jenis cuti bawaan). Detail: `docs/leave.md`.
  - Selesai: OVT (2026-11-29; aturan lembur tertahan DEC-02, upah dan batas jam DEC-04). Detail: `docs/overtime.md`.
  - Gerbang akhir 2026-11-29: 1304 test lulus (40 guard); 47 skenario bersamaan MySQL lulus (43 dalam uji penuh 10 putaran, 4 sisanya saat diulang). Koneksi MySQL memakai READ COMMITTED dan aturan penguncian ada di `docs/konvensi.md`; deadlock serupa di modul Fase 1 ikut diperbaiki. Belum diuji: keyboard dan zoom 200% (UX-11), GPS/kamera ponsel asli, dialog konfirmasi di browser. Terbuka: `upload_max_filesize` perlu minimal 6M; cuti yang disetujui sesudah lembur disetujui tidak membatalkan lembur itu. Berikutnya Fase 3: FRM, WRK, KPI, PER.
- [ ] Fase 3 Performance: FRM, WRK, KPI, PER
  - Selesai: FRM (2026-11-29; prioritas penugasan dan batas teknis tertahan DEC-03, matriks role DEC-08; belum ada template bawaan). Detail: `docs/forms.md`. Layout portal Employee dan beranda sudah mengikuti acuan desain (2026-11-29; persentase kehadiran sementara, DEC-02). Berikutnya WRK.
  - Selesai: WRK (2026-11-29; tanggal dan batas foto tertahan DEC-03, matriks role DEC-08). Diuji dengan suite normal; jam dipaksa dan skenario bersamaan MySQL untuk WRK ditunda ke gerbang Fase 3 (keputusan pemilik proyek). Detail: `docs/work-reports.md`.
  - Selesai: KPI (2026-11-29; rumus, periode, dan sumber tertahan DEC-03, matriks role DEC-08; belum ada template bawaan). Diuji dengan suite normal; jam dipaksa dan skenario bersamaan MySQL untuk KPI ditunda ke gerbang Fase 3. Detail: `docs/kpi.md`.
  - Selesai: PER (2026-11-29; nilai manual dan aturan revisi tertahan DEC-03, matriks role DEC-08). Diuji dengan suite normal; jam dipaksa dan skenario bersamaan MySQL untuk PER ditunda ke gerbang Fase 3. Detail: `docs/performance.md`.
  - Gerbang 2026-11-29: 1466 test lulus pada tiga jam paksa dan jam normal, 40 guard, pint bersih. Uji bersamaan MySQL: 23 skenario Fase 3 lulus (2 putaran); uji penuh 10 putaran dihentikan atas permintaan pemilik proyek sesudah 34 dari 70 skenario lulus tanpa gagal (Fase 1 semua, Fase 2 sebagian). Fase 3 belum dicentang: jalankan `composer test:concurrency` penuh sebelum go-live. Belum diuji: keyboard dan zoom 200% (UX-11).
- [ ] Fase 4 Hiring: CAR, ATS, ASM, CTR, ONB
  - Selesai: ATS-001 lowongan (2026-11-29, dikerjakan lebih dulu; `docs/recruitment.md`) dan CAR (2026-11-29; privasi, CV, status publik tertahan DEC-05; `docs/career.md`). Diuji sederhana atas permintaan pemilik proyek.
  - Selesai: ATS, ASM, CTR, ONB (2026-11-30; tahap, penawaran, nomor dan isi kontrak, persyaratan onboarding tertahan DEC-05/06, role DEC-08). E2E-01 lulus; 1492 test. Diuji sederhana (tanpa uji bersamaan MySQL dan tanpa cek tampilan 360 px untuk halaman baru). Detail: `docs/{recruitment,assessment,contract,onboarding}.md`. Fase 4 belum dicentang sampai gerbang penuh dijalankan.
- [ ] Fase 5 Payroll: PAY, TAX, BEN (formula tertahan DEC-04; parallel run dengan data client sebelum go-live)
  - Kerangka selesai ditulis 2026-11-30 (BEN, TAX, PAY; E2E-04 dengan angka contoh lulus). Formula tertahan DEC-04; belum parallel run; belum diuji bersamaan MySQL. Detail: `docs/payroll.md`.
- [ ] Fase 6 Employee services: HLP, ESS, DASH, RPT, migrasi data, UAT lintas portal
  - HLP, ESS, DASH, RPT selesai ditulis 2026-11-30 (SLA dan antrean tertahan DEC-07, matriks role DEC-08); E2E-05 dan E2E-06 lulus. Migrasi data belum dijalankan (data client belum ada) dan UAT manual belum dilakukan. Diuji sederhana (tanpa uji bersamaan MySQL). Detail: `docs/{helpdesk,ess,dashboard,reports,migration,uat}.md`.
- [ ] Fase 7 Enhancement: REI, OFF, TRN, AST, CPT, BIL (hanya jika disetujui)
  - Disetujui dan selesai ditulis 2026-11-30 (REI, AST, OFF, TRN, CPT, BIL; nilai sementara DEC-04/06/08/09). Diuji sederhana: belum uji bersamaan MySQL dan UAT manual. Detail: `docs/{reimbursement,asset,offboarding,training,client-portal,billing}.md`.

## Di luar scope awal

ERP/akuntansi penuh, transfer bank langsung, tanda tangan elektronik tersertifikasi, integrasi portal kerja eksternal, aplikasi mobile native. Jangan dikerjakan kecuali pengguna menyatakannya.

## Gaya kerja

- Jawab dan lapor dalam bahasa Indonesia, ringkas.
- Jangan commit ke git kecuali diminta pengguna.
- Jangan mengubah `prd.md`. Jika PRD tampak salah atau bertentangan, laporkan dan minta keputusan.
- Jangan menjalankan perintah destruktif (`migrate:fresh` di luar dev, hapus data) tanpa konfirmasi.