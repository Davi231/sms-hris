# prompts.md — Prompt kerja SMS HRIS untuk Claude Code

Cara pakai: salin blok prompt (yang di dalam tanda kutip tiga) ke Claude Code. Ganti `{{...}}` sesuai kebutuhan. Aturan tetap sudah ada di `CLAUDE.md` dan spesifikasi di `prd.md`, jadi prompt tidak mengulanginya. Satu sesi untuk satu modul atau satu kelompok kecil modul; mulai sesi baru (`/clear`) setiap pindah modul agar konteks tetap bersih.

Urutan: A (sekali: A1, A2, A3; A3b untuk menyesuaikan tampilan) → B (Fase 0) → C per fase (Fase 1 sampai 7) → D di akhir tiap fase. E sampai H dipakai kapan saja.

---

## A. Persiapan (sekali)

### A1. Kickoff proyek

```
Baca CLAUDE.md dan bagian A, B, C, F.1, F.3, L di prd.md.
Buat proyek Laravel 12 di folder ini TANPA menimpa CLAUDE.md, prd.md, prompts.md. Jika folder tidak kosong, buat di folder sementara lalu pindahkan isinya.
Pasang: Livewire 3, Tailwind, Pest (+ plugin Laravel), Pint, dan paket terjemahan laravel-lang/lang (id, en). Konfigurasi MySQL 8 lewat .env.example (tanpa kredensial asli) dan queue database.
Buat struktur app/Modules/ dan app/Support/{Approval,Audit,Notification,Concerns,Scope} sesuai CLAUDE.md, autoload PSR-4 untuk namespace App\Modules.
Buat tiga layout dasar (Management, Employee, Career) dengan navigasi dari prd.md bagian J: Management 12 menu, Employee 11 menu (menu bawah: Home, Activity, Inbox, Profile), Career 5 menu. Menu hanya kerangka, belum berisi modul.
Siapkan i18n sesuai bagian "Bahasa (i18n)" di CLAUDE.md: locale default id, fallback id, migrasi kolom users.locale (nullable), middleware SetLocale, file lang/{id,en}/common.php, dan pengalih bahasa ID/EN di header layout Management (di Employee dan Career cukup disiapkan). Seluruh menu dan label layout dasar sudah memakai kunci terjemahan, tanpa teks langsung. Tulis test: pengalih menyimpan preferensi, urutan penentuan locale benar, dan halaman login tampil di kedua bahasa.
Jangan mengerjakan modul apa pun. Jalankan test bawaan, lalu laporkan struktur folder, versi paket, dan hal yang perlu keputusan saya.
```

### A2. Guard test

```
Baca bagian "Guard test" di CLAUDE.md dan bagian L.1 di prd.md.
Buat fondasi minimum yang dibutuhkan guard: interface App\Support\Approval\Approvable (creatorId(): int, status(): string), App\Support\Approval\ApprovalEngine::approve(Approvable $item, User $actor): void yang melempar SelfApprovalException jika actor adalah pembuat, trait Lockable (isLocked(): bool), trait HasEffectiveDating, dan trait/atribut Idempotent.
Tulis tujuh guard Pest di tests/Guards/ sesuai daftar di CLAUDE.md (termasuk guard paritas terjemahan id/en). Tulis test dulu, pastikan gagal karena alasan yang benar, lalu buat implementasi minimum. Guard yang belum punya objek nyata (mis. master Employee) dibuat dengan model uji sementara di tests/Support, dan beri catatan guard mana yang perlu diperluas saat modul terkait dibangun.
Laporkan hasil ./vendor/bin/pest dan daftar guard beserta apa yang dijaganya.
```

### A3. Design system dari moodboard

```
Baca bagian "UI dan design system" di CLAUDE.md dan lihat docs/design/moodboard.png dengan teliti.
Bangun design system sebelum modul apa pun:
1. Token warna, tipografi (Plus Jakarta Sans + Inter via @fontsource), radius, dan bayangan di tema Tailwind (resources/css/app.css, @theme). Tidak ada hex di komponen.
2. Komponen baku di resources/views/components/ui/ sesuai daftar di CLAUDE.md. Setiap komponen punya state: default, hover, fokus terlihat, disabled, error, loading.
3. Layout Management, Employee, Career memakai komponen itu dan mengikuti moodboard (sidebar navy + topbar; header mobile + menu bawah; navbar + hero). Isi menu dari prd.md bagian J, bukan dari moodboard. Tandai aset yang belum ada (logo, foto) dengan TODO-ASSET.
4. Halaman login sesuai moodboard, dengan pengalih ID/EN.
5. Halaman pratinjau komponen di /dev/design-system (hanya aktif saat APP_ENV=local, tidak boleh bisa diakses di produksi; tambahkan test untuk itu).
Perhatikan peringatan kontras di CLAUDE.md: jangan teks putih tipis di atas orange atau bright. Uji di lebar 360, 390, 1024, dan 1440 px, dan keyboard saja.
Tampilkan hasilnya dengan screenshot jika tersedia, lalu laporkan komponen yang dibuat dan bagian moodboard yang sengaja tidak diikuti beserta alasannya. Tunggu persetujuan saya sebelum lanjut.
```

### A3b. Sesuaikan tampilan dengan prototype (setelah A3, bisa kapan saja, juga setelah modul berjalan)

```
Baca bagian "UI dan design system" di CLAUDE.md dan lihat docs/design/management-desktop.png, docs/design/employee-mobile.png, lalu docs/design/moodboard.png. Gambar pertama dan kedua adalah acuan utama; abaikan bilah "Pilih Prototype View" di dalamnya.
Ini perubahan tampilan saja: jangan mengubah logika bisnis, Action, Policy, migrasi, atau rute.
Langkah 1, audit (tanpa mengubah kode): daftar semua halaman dan komponen yang sudah ada (login, layout, dashboard, halaman AUTH/RBAC/APR/NTF/AUD, dst.). Tandai mana yang sudah memakai komponen resources/views/components/ui dan mana yang memakai gaya langsung. Beri perkiraan ukuran pekerjaan dan tunggu persetujuan saya.
Langkah 2, setelah disetujui: (a) perbarui token tema (tambah success dan violet dari screenshot), (b) sesuaikan komponen baku dan buat yang baru bila perlu (stat-card dengan ubin ikon bertint, banner dashboard, chip pengguna di topbar, pencarian dengan placeholder per menu, attendance-ring hijau, feature-tile aktif/pasif, schedule-card, bottom-nav mengambang), (c) ubah layout Management mengikuti screenshot desktop, (d) ubah layout Employee menjadi dikunci tampilan mobile: kontainer max 430 px rata tengah, bingkai ponsel di layar lebar, menu bawah dibatasi lebar kontainer, (e) pindahkan halaman yang memakai gaya langsung ke komponen baku. Teks tetap lewat terjemahan id/en.
Langkah 3, uji: lebar 360, 390, 768, 1024, 1440 px; Employee di layar 1440 px harus tampil sebagai kolom mobile di tengah tanpa scroll horizontal; tombol Clock In tidak terpotong; kontras sesuai catatan di CLAUDE.md (jangan teks putih tipis di atas accent). Jalankan ./vendor/bin/pest dan ./vendor/bin/pint, semuanya harus tetap lulus.
Laporkan: halaman yang diubah, komponen baru, bagian screenshot yang sengaja tidak diikuti beserta alasannya.
```

---

## B. Fase 0: fondasi bersama

### B1. AUTH + RBAC

```
Kerjakan modul AUTH dan RBAC. Ikuti "Alur kerja per modul" di CLAUDE.md.
Baca ## [AUTH] dan ## [RBAC] di prd.md, serta bagian L dan L.1, UAT-AUTH, UAT-RBAC, UX-04 sampai UX-09.
Titik penting: aktivasi dan reset password pakai token sekali pakai dan reset mencabut sesi lama; akun nonaktif ditolak tanpa membocorkan apakah akun ada; MFA wajib untuk login administratif; percobaan login dibatasi. RBAC memisahkan role (kemampuan), scope (wilayah/proyek/site/bawahan), dan field permission; grant tidak boleh melampaui kewenangan pemberi; tidak boleh self-escalation; ada preview effective permission.
Evaluasi akses sesuai L.1 dalam satu tempat (Policy dasar/Gate resolver di app/Support/Scope), bukan tersebar.
Seed role dari bagian L sebagai data awal, tetapi tandai TODO-DEC-08 karena role aktual belum disahkan.
Berhenti setelah rencana dan tunggu persetujuan saya sebelum menulis kode.
```

### B1b. Sederhanakan login (setelah B1)

```
Baca bagian "Keputusan pengguna yang menyimpang dari PRD" di CLAUDE.md. Hasil B1 perlu disederhanakan; jangan mengubah prd.md.
Lihat dulu apa yang sudah dibuat di B1 (migrasi, Action, middleware, rute, view, test) dan beri saya rencana perubahan: apa yang dihapus, diubah, dipertahankan. Tunggu persetujuan, lalu kerjakan dengan test lebih dulu.
Yang diinginkan:
1. Hapus verifikasi email: MustVerifyEmail, rute/view/notifikasi verifikasi, dan alur aktivasi lewat token. Kolom email_verified_at tidak dipakai (boleh dibiarkan).
2. Status akun hanya Active/Inactive (enum UserStatus, label lewat terjemahan id/en). Tambah kolom must_change_password dan last_login_at jika belum ada.
3. Login: satu form, email atau username + password, "Ingat saya". Hanya status Active yang bisa masuk. Pesan error generik yang sama untuk password salah, akun tidak ada, dan akun nonaktif. Pembatasan percobaan per kombinasi identitas + IP. Regenerasi session saat berhasil. Catat sukses dan gagal ke audit log.
4. Middleware EnsureAccountActive di setiap request terautentikasi: akun yang berubah menjadi Inactive langsung di-logout pada request berikutnya. Action DeactivateUser mengubah status, menghapus semua session pengguna itu (driver database), merotasi remember_token, dan mencabut token API bila ada. Action ActivateUser kebalikannya. Keduanya butuh permission, mengikuti scope, dan masuk audit; tidak boleh menonaktifkan diri sendiri.
5. Reset password oleh admin: Action ResetUserPassword (permission sendiri, mengikuti scope) membuat password sementara yang ditampilkan sekali kepada admin, tidak disimpan dan tidak masuk log, mengatur must_change_password = true, dan mencabut semua session. Middleware RequirePasswordChange memaksa halaman ganti password sebelum halaman lain. Pengguna juga bisa ganti password sendiri di Profil (butuh password lama; mencabut session lain). Aturan password minimum 8 karakter, tandai TODO-DEC-08.
6. Link "Lupa password?" di halaman login hanya menampilkan petunjuk menghubungi admin/HR (teks terjemahan id/en); tidak ada pengiriman email.
7. MFA admin: jangan dihapus. Pindahkan ke belakang parameter CFG auth.admin_mfa_required (default false), uji dua keadaannya.
8. Perbarui test: hapus test verifikasi email dan token aktivasi/reset; pertahankan atau sesuaikan: akun inactive ditolak, pesan error generik, throttle, sesi dicabut saat dinonaktifkan (UX-09), reset admin mencabut sesi dan memaksa ganti password, password sementara tidak muncul di log.
9. Catat penyimpangan ini di docs/decisions.md (butir baru "Penyimpangan dari PRD", tanggal 2026-11-25, rujuk AUTH-001, AUTH-003, AUTH-004, NFR-01, DEC-08).
Jalankan ./vendor/bin/pest dan ./vendor/bin/pint; laporkan file yang dihapus/diubah dan hasil test.
```

### B2. APR + NTF + AUD

```
Kerjakan modul APR, NTF, AUD sebagai satu kelompok (fondasi bersama). Ikuti "Alur kerja per modul" di CLAUDE.md.
Baca ## [APR], ## [NTF], ## [AUD] di prd.md, bagian F.1 (BR-04, BR-05, BR-09), F.3, dan H.3 baris "Semua modul → APR / NTF / AUD".
APR: workflow dapat dikonfigurasi per jenis transaksi dan scope, snapshot workflow disimpan, tidak ada self-approval, dua approver bersamaan tidak menghasilkan keputusan ganda (row lock). NTF: inbox sebagai sumber status, kegagalan kirim tidak membatalkan transaksi, retry terbatas, isi tidak memuat nominal atau dokumen sensitif. AUD: append-only, redaksi rahasia, akses terbatas, kegagalan audit pada transaksi kritis memblokir commit.
Pakai kontrak yang sudah dibuat di A2 (Approvable, ApprovalEngine); jangan membuat versi kedua.
Berhenti setelah rencana dan tunggu persetujuan saya.
```

### B3. CFG + DOC

```
Kerjakan modul CFG dan DOC (fondasi). Ikuti "Alur kerja per modul" di CLAUDE.md.
Baca ## [CFG], ## [DOC] di prd.md, NFR-02 dan NFR-03 di bagian D09, serta BR-07 dan BR-10.
CFG: parameter berversi dan bertanggal efektif (Draft → Validated → Approved → Effective → Retired), validasi tipe/rentang, rollback lewat versi baru. Ini tempat semua nilai TODO-DEC disimpan; sediakan helper untuk membaca parameter pada tanggal tertentu.
DOC: upload privat, validasi ukuran, MIME dan ekstensi, tautan akses berumur pendek, akses terunduh diaudit, tidak ada tautan publik. Pindai malware dibuat sebagai antarmuka dengan implementasi sementara (TODO-DEC-08) kecuali saya tentukan lain.
Berhenti setelah rencana.
```

---

## C. Prompt per modul (templat) dan per fase

### C0. Templat modul

```
Kerjakan modul {{ID}} ({{NAMA}}). Ikuti "Alur kerja per modul" dan "Definition of Done" di CLAUDE.md.
Baca ## [{{ID}}] di prd.md dan bagian lintas modul yang disebut modul itu. Cek juga H.3 untuk integrasi, dan peta DEC di CLAUDE.md.
Semua teks UI memakai kunci terjemahan id dan en (lihat "Bahasa (i18n)" di CLAUDE.md).
Tampilan hanya memakai komponen dan token dari design system ("UI dan design system" di CLAUDE.md); jangan membuat gaya baru. Jika komponen yang dibutuhkan belum ada, usulkan dulu.
Mulai dengan ringkasan scope, DEC yang menyentuh, dan rencana. Tunggu persetujuan saya. Setelah disetujui, kerjakan subfitur satu per satu dengan test lebih dulu. Di akhir beri laporan: selesai, tertahan DEC (nilai sementara), di luar scope, hasil pest.
```

### C1. Fase 1 Foundation

Urutan: ORG → EMP → CLI → PRO → SITE → ASN → MAN. Pakai C0 untuk masing-masing, dengan tambahan catatan ini:

- ORG: atasan tidak boleh membentuk siklus (UAT-ORG); unit dan jabatan bertanggal efektif; bedakan departemen internal dan kelompok layanan.
- EMP: import dengan preview dan validasi per baris, duplikat ditolak; perubahan rekening/identitas butuh approval dan yang pending tidak masuk payroll; field sensitif dibatasi (NIK, rekening).
- CLI, PRO, SITE: nonaktif tidak menghapus histori; geofence bertanggal efektif; satu proyek dapat memiliki beberapa site.
- ASN: mutasi menutup assignment lama dan membuat baru tanpa ganti ID; tolak tumpang tindih kecuali kebijakan mengizinkan (TODO-DEC-01).
- MAN: kuota, shortage = max(0, kuota − assignment aktif unik yang memenuhi posisi/site), kuota nol ditampilkan N/A (H.1); approval sebelum lowongan dipublikasikan.

```
Kerjakan Fase 1 satu modul per sesi dengan urutan ORG, EMP, CLI, PRO, SITE, ASN, MAN. Untuk modul {{ID}}, gunakan templat C0 dan catatan Fase 1 di prompts.md. Setelah modul ini selesai, perbarui checklist Progress di CLAUDE.md dan sebutkan modul berikutnya.
```

### C2. Fase 2 Workforce

Urutan: SHF → ATT → LEV → OVT.

- SHF: dua orang di divisi sama dapat berbeda jadwal; jadwal overlap ditolak; publish memicu notifikasi dan konflik harus selesai sebelum publish; shift lintas tengah malam (22.00–06.00) satu jadwal kerja; versi jadwal terpublikasi disimpan.
- ATT: waktu dari server, GPS/selfie sesuai policy, retry tidak membuat duplikat, di luar radius ditolak atau jadi exception, izin GPS ditolak memberi jalur koreksi, jangan tampilkan sukses sebelum server mengonfirmasi, clock out esok hari tetap terhubung shift asal (E2E-02). Radius, toleransi, offline, dan istirahat = TODO-DEC-02.
- LEV dan OVT: hanya transaksi tervalidasi yang masuk snapshot cut-off payroll (H.3); keputusan cuti mengubah saldo sekali. Konfirmasi dengan saya dulu apakah keduanya dinaikkan ke P0.

```
Kerjakan Fase 2 dengan urutan SHF, ATT, LEV, OVT. Untuk modul {{ID}}, gunakan templat C0 dan catatan Fase 2 di prompts.md. Ingat semua nilai aturan absensi adalah TODO-DEC-02: simpan di parameter CFG berversi, jangan hardcode.
```

### C3. Fase 3 Performance

Urutan: FRM → WRK → KPI → PER.

- FRM: field teks/angka/pilihan/checklist/tanggal/foto, validasi (wajib, rentang, jumlah foto), template per layanan/proyek/individu, versioning agar laporan lama tidak berubah.
- WRK: draft/submit, field wajib divalidasi saat submit, upload foto privat dengan status per file (UX-03: satu foto gagal tidak membatalkan dua lainnya), upload gagal tidak membuat status submitted, review supervisor dalam scope, revisi mengubah versi bukan histori (E2E-03).
- KPI dan PER: bobot total 100%, skor = aktual/target × 100 sebagai contoh (H.1), indikator kosong tidak dianggap nol diam-diam, hanya laporan approved sebagai sumber, hasil final dipublikasikan setelah approval, KPI tidak otomatis memotong gaji. Bobot dan formula pasti = TODO-DEC-03.

```
Kerjakan Fase 3 dengan urutan FRM, WRK, KPI, PER. Untuk modul {{ID}}, gunakan templat C0 dan catatan Fase 3 di prompts.md.
```

### C4. Fase 4 Hiring

Urutan: CAR → ATS → ASM → CTR → ONB.

- CAR: hanya lowongan aktif tampil; lowongan ditutup saat submit memberi pesan dan profil tetap tersimpan; satu aplikasi aktif per kandidat per lowongan; pelamar hanya melihat data sendiri (UX-08); nomor referensi lamaran.
- ATS: tahap dapat dikonfigurasi per jenis layanan; keputusan manusia dan alasan tercatat; konversi hired → employee idempotent dan hanya satu identitas (E2E-01); manpower request approved sebagai syarat lowongan.
- ASM: skor tidak menjadi keputusan otomatis.
- CTR: template berversi dan disahkan, field kosong memblokir finalisasi, nomor unik, dokumen final immutable, status signed hanya dari bukti; PKWT/PKWTT, penomoran, penandatangan = TODO-DEC-06.
- ONB: aktivasi employee mengikuti checklist dan kontrak signed.

```
Kerjakan Fase 4 dengan urutan CAR, ATS, ASM, CTR, ONB. Untuk modul {{ID}}, gunakan templat C0 dan catatan Fase 4 di prompts.md. Pastikan skenario E2E-01 punya test di akhir fase.
```

### C5. Fase 5 Payroll (tertahan DEC-04)

```
Kerjakan Fase 5 (PAY, TAX, BEN) dengan urutan BEN, TAX, PAY. Untuk modul {{ID}}, gunakan templat C0.
PENTING: formula gaji, prorata, lembur, THR, BPJS, PPh 21, dan pembulatan BELUM diputuskan (DEC-04). Bangun kerangka saja: struktur gaji individu bertanggal efektif, periode dan cut-off, snapshot input tervalidasi, status batch (Open → Cut-off → Calculated → Reviewed → Approved → Payment Pending → Paid/Reconciled → Closed), lock periode, adjustment/reversal, approval terpisah dari pembayaran, publish slip, ekspor bank terbatas. Rumus kalkulasi dibuat sebagai strategi yang membaca parameter CFG berversi; isi dengan contoh dummy dari H.2 (A = 5.250.000, B = 5.050.000) hanya untuk test, dan tandai TODO-DEC-04 pada setiap rumus. Jangan memasukkan tarif legal apa pun.
Test wajib: dua pegawai gaji berbeda menghasilkan slip berbeda; periode closed tidak berubah saat gaji baru aktif; retry pembayaran tidak menggandakan transfer; Payroll Staff tidak bisa approve (UX-04); employee A tidak bisa membuka slip B (UX-05); Tax tidak melihat rekening tanpa grant (UX-06).
```

### C6. Fase 6 Employee services

Urutan: HLP → ESS → DASH → RPT, lalu migrasi data dan UAT lintas portal.

- HLP: routing berdasar kategori/scope/kerahasiaan; tiket gaji ke antrean Payroll; tiket rahasia tidak terlihat staf tanpa grant, termasuk pencarian dan ekspor (UX-10); penyelesaian tiket tidak langsung mengubah data payroll/kontrak.
- ESS dan DASH: employee hanya data sendiri; angka kartu konsisten dengan daftar drill-down; data belum tersedia ditampilkan sebagai belum tersedia, bukan nol.
- RPT: ekspor punya permission terpisah, filter di server, masking.

```
Kerjakan Fase 6 dengan urutan HLP, ESS, DASH, RPT. Untuk modul {{ID}}, gunakan templat C0 dan catatan Fase 6 di prompts.md. Setelah RPT, jalankan skenario E2E-05 (akses negatif lintas role, site, field) dan E2E-06 sebagai test.
```

### C7. Fase 7 Enhancement

```
Kerjakan modul {{ID}} dari Fase 7 hanya jika saya sudah menyetujui modul ini masuk rilis (DEC-09). Jika belum, berhenti dan tanyakan. Jika sudah, gunakan templat C0.
```

---

## D. Gerbang akhir fase

```
Lakukan gerbang akhir untuk Fase {{N}}. Baca exit gate fase tersebut di prd.md bagian D10 (Roadmap) dan skenario E2E/UAT yang relevan di bagian I.1 dan N.
Jalankan ./vendor/bin/pest dan ./vendor/bin/pint. Periksa setiap modul fase ini terhadap Definition of Done di CLAUDE.md dan tandai yang belum.
Laporkan: hasil test, modul yang memenuhi gate, kekurangan, TODO-DEC yang masih terbuka, dan risiko. Jangan mengubah kode; usulkan perbaikan saja. Jika semua memenuhi, perbarui checklist Progress di CLAUDE.md.
```

---

## E. Review modul terhadap PRD

```
Review modul {{ID}} terhadap prd.md tanpa mengubah kode.
Bandingkan setiap subfitur, aturan BR/WF/EX/UAT, halaman, dan aksi role di bagian L dengan implementasi. Periksa juga: otorisasi di server untuk setiap aksi, scope data, self-approval, effective dating, hard delete, dan keberadaan test akses negatif.
Laporkan tabel: item PRD, status (ada / sebagian / tidak ada / menyimpang), lokasi kode, catatan. Pisahkan temuan keamanan dan akses sebagai prioritas tertinggi.
```

## F. Bugfix

```
Ada bug: {{DESKRIPSI, langkah reproduksi, hasil yang diharapkan}}.
Tulis dulu test yang gagal dan mereproduksi bug; tunjukkan outputnya. Cari penyebab akar sebelum mengubah kode. Perbaiki seminimal mungkin, jalankan test modul dan seluruh tests/Guards, lalu laporkan penyebab, perbaikan, dan test yang ditambahkan. Jika bug menunjukkan PRD ambigu, laporkan, jangan menebak.
```

## G. Client memutuskan sebuah DEC

```
Client memutuskan {{DEC-xx}}: {{ISI KEPUTUSAN, tanggal efektif}}.
Cari semua TODO-DEC-xx di kode dan docs/decisions.md. Tampilkan daftar tempat yang terdampak sebelum mengubah. Setelah saya setujui: ubah parameter di CFG (versi baru bertanggal efektif), hapus komentar TODO-DEC-xx, perbarui test dan docs/decisions.md (jawaban, tanggal, requirement terdampak), lalu jalankan seluruh test. Jika keputusan bertentangan dengan prd.md, laporkan konfliknya dulu.
```

## H. Melanjutkan sesi dan perubahan PRD

### H1. Lanjut kerja

```
Baca CLAUDE.md (terutama Progress) dan docs/decisions.md. Lihat git status/diff jika ada. Beritahu saya: modul terakhir yang selesai, yang sedang berjalan, TODO-DEC yang menumpuk, dan usulan modul berikutnya sesuai urutan fase. Jangan mulai mengerjakan sebelum saya setuju.
```

### H2. Client mengubah PRD

```
PRD berubah: {{RINGKASAN PERUBAHAN}}. Jangan mengedit prd.md sendiri. Analisis dampak: modul, subfitur, tabel/migrasi, role/scope, test, dan DEC yang terkait; bedakan yang sudah dibangun dan belum. Beri perkiraan ukuran perubahan (kecil/sedang/besar) dan usulan urutan kerja. Tunggu persetujuan sebelum menyentuh kode.
```