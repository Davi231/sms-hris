# SMS HRIS — PRD (versi padat untuk pengembangan)

Sumber: PRD SMS HRIS V1.3 (PT Sadawira Multi Solusi, 24 November 2026), draft belum disetujui client. File ini hasil pemadatan: isi dan ID asli dipertahankan, kalimat templat yang berulang (user story dan frasa "uji dengan data valid…") dihapus.

Cara mencari: setiap modul berjudul `## [ID] Nama` (contoh `## [PAY] Payroll Management`); cari dengan `grep -n "^## \[PAY\]" prd.md`. Aturan umum ada di bagian C, F, H, L. Keputusan yang masih terbuka ada di bagian I.3 dan N.2.

Prasyarat umum semua subfitur: akun aktif (kecuali halaman publik), konfigurasi terkait tersedia, data referensi valid. Output: transaksi atau tampilan sesuai subfitur; mutasi kritis dicatat. Semua subfitur diuji dengan data valid dan pengguna sesuai scope; permintaan tanpa izin ditolak tanpa mengubah data. Detail formula, batas dan tahap yang belum disahkan tetap TBD.

Kode: P0 wajib rilis inti; P1 enhancement; P2 opsional. TAL = benchmark konseptual Talenta; SMS = inferensi bisnis outsourcing; REQxx = permintaan klien; ADD = usulan; SYS = fondasi teknis.


# A. Baseline produk dan benchmark

Tujuan: memusatkan SDM dan tenaga outsourcing dari rekrutmen, kontrak, penempatan, shift, absensi, pelaporan, KPI, payroll hingga bantuan karyawan. Tiga portal inti: Management (desktop responsive), Employee (mobile-first), Career (publik + akun pelamar). Client Portal opsional.

  ----------------------------------------------------------------------------------------------------------------------------
  Layanan                             Jenis layanan
  ----------------------------------- ----------------------------------------------------------------------------------------
  Facility                            Cleaning Service, Housekeeping, Gardening, Pest Control, High Risk Cleaning, Handy Man

  Security                            Service Guard, VIP Bodyguard

  Support                             Office Boy/Girl, Admin, Driver, Receptionist, Warehouse, Production

  Agency                              Sales Motorist, Event Organizer, Sales Promotion, Beauty Advisor, Merchandiser
  ----------------------------------------------------------------------------------------------------------------------------

Company profile hlm. 7--14 mendukung empat kelompok layanan, 19 jenis layanan, cakupan nasional dan kemitraan rekrutmen. Kelompok layanan bukan otomatis departemen resmi.

## Benchmark publik yang diverifikasi

  -----------------------------------------------------------------------------------------------
  Referensi                                  Adaptasi SMS
  ------------------------------------------ ----------------------------------------------------
  Talenta menu HRIS / Employee Profile       EMP, ORG, DASH, dokumen dan profil

  Talenta Time / Attendance / Import Shift   ATT, SHF, LEV, OVT; override individu dan site SMS

  Talenta Payroll / fitur HRIS               PAY, TAX, BEN; struktur gaji efektif per orang

  Talenta ESS                                ESS, pengajuan, slip dan profil

  Talenta Recruitment / fitur HRIS           CAR, ATS, ASM, ONB; pipeline per kebutuhan klien

  Talenta HR Analytics / fitur HRIS          RPT, KPI, PER; indikator per layanan
  -----------------------------------------------------------------------------------------------

Benchmark ini berbasis dokumentasi publik, bukan audit akun atau seluruh paket Talenta. Sumber URL pada bagian akhir.


# B. Indeks modul

| ID | Modul | Prioritas | Baseline V1.0 | Subfitur |
|---|---|---|---|---|

| AUTH | Authentication & Authorization | P0 | FR-03 | 4 |

| DASH | Dashboard Management | P0 | FR-14 | 4 |

| EMP | Employee Management | P0 | FR-01 | 4 |

| ORG | Organization Management | P0 | FR-01 | 4 |

| CLI | Client Management | P0 | FR-02 | 4 |

| PRO | Project Management | P0 | FR-02 | 4 |

| SITE | Work Location Management | P0 | FR-02,04 | 4 |

| ASN | Employee Placement & Mutation | P0 | FR-02 | 4 |

| MAN | Manpower Management | P0 | FR-02,11 | 4 |

| ATT | Attendance Management | P0 | FR-04 | 5 |

| SHF | Advanced Shift Management | P0 | FR-05 | 5 |

| LEV | Leave & Permission | P1 | FR-03,14 | 4 |

| OVT | Overtime Management | P1 | FR-08 | 4 |

| WRK | Work Activity Management | P0 | FR-06 | 5 |

| FRM | Dynamic Form Builder | P0 | FR-06 | 4 |

| KPI | KPI Management | P0 | FR-07 | 4 |

| PER | Performance Management | P0 | FR-07 | 4 |

| PAY | Payroll Management | P0 | FR-08 | 6 |

| TAX | Tax Management | P0 | FR-09 | 4 |

| BEN | BPJS & Employee Benefits | P0 | FR-09 | 4 |

| REI | Reimbursement Management | P1 | FR-14 | 4 |

| CAR | Career Portal | P0 | FR-10 | 4 |

| ATS | Recruitment & ATS | P0 | FR-11 | 5 |

| ASM | Candidate Assessment | P0 | FR-11 | 4 |

| ONB | Employee Onboarding | P0 | FR-11 | 4 |

| OFF | Employee Offboarding | P1 | FR-14 | 4 |

| CTR | Automatic Contract Generator | P0 | FR-12 | 5 |

| DOC | Document Management | P0 | FR-01,12 | 4 |

| HLP | Employee Helpdesk | P0 | FR-13 | 5 |

| TRN | Training & Certification | P1 | FR-14 | 4 |

| AST | Asset Management | P1 | FR-14 | 4 |

| ESS | Employee Self-Service | P0 | FR-14 | 5 |

| CPT | Client Portal | P2 | FR-02,14 | 4 |

| BIL | Billing & Invoice | P2 | FR-02,08 | 4 |

| APR | Approval Management | P0 | FR-03 | 4 |

| NTF | Notification Management | P0 | FR-03,14 | 4 |

| RPT | Reports & Analytics | P0 | FR-02,14 | 4 |

| RBAC | Role & Permission Management | P0 | FR-03,14 | 4 |

| CFG | System Configuration | P0 | FR-03 | 4 |

| AUD | Audit Log & Security | P0 | FR-03 | 4 |


Total: 40 modul, 169 subfitur (P0: 32 modul/137 subfitur; P1: 6/24; P2: 2/8).


# C. Traceability, aturan lintas modul dan release gate

  ------------------------------------------------------------------------------------
  REQ                     Permintaan                  Modul
  ----------------------- --------------------------- --------------------------------
  R01                     Absensi online              ATT, SITE

  R02                     Shift per individu/divisi   SHF

  R03                     Laporan foto                WRK, FRM

  R04                     KPI                         KPI, PER

  R05                     Gaji berbeda                PAY, TAX, BEN

  R06                     Portal melamar              CAR

  R07                     Kontrak otomatis            CTR, DOC

  R08                     Customer service            HLP

  R09                     Seleksi                     ATS, ASM, ONB

  R10                     Akses employee/admin        ESS, DASH, RBAC

  R11                     Admin fungsional            AUTH, RBAC, TAX, PAY, ATS, EMP
  ------------------------------------------------------------------------------------

## Aturan lintas modul

Default deny dan scope server-side; perubahan historis bertanggal efektif; data payroll dan kontrak final menggunakan snapshot; tidak ada self-approval kritis; status pembayaran terpisah dari approval; data foto/GPS dikumpulkan sesuai tujuan; pelamar dipisahkan dari employee aktif. KPI tidak otomatis menjadi potongan gaji. Cuti/lembur P1 naik P0 bila menjadi input wajib payroll.

## Alur utama

Manpower request → lowongan → lamaran → screening/interview/assessment → offering/hiring → kontrak → onboarding → penempatan → shift/absensi dan laporan → KPI → payroll/tax → pembayaran dan slip. Helpdesk berjalan paralel.


# D. Baseline V1.0 (dipertahankan)


## D01 / Konteks, tujuan dan scope

PT SMS menyediakan empat kelompok layanan dan 19 jenis pekerjaan/layanan, dengan cakupan operasional lintas wilayah. Sistem perlu membedakan unit internal perusahaan, kelompok layanan, klien, proyek, site dan penempatan karyawan. Kelompok layanan pada company profile tidak otomatis merupakan struktur departemen resmi.

  ----------------------------------------------------------------------------------------------------------------------------
  Kelompok layanan                    Jenis layanan berdasarkan company profile
  ----------------------------------- ----------------------------------------------------------------------------------------
  Facility                            Cleaning Service, Housekeeping, Gardening, Pest Control, High Risk Cleaning, Handy Man

  Security                            Service Guard, VIP Bodyguard

  Support                             Office Boy/Girl, Admin, Driver, Receptionist, Warehouse, Production

  Agency                              Sales Motorist, Event Organizer, Sales Promotion, Beauty Advisor, Merchandiser
  ----------------------------------------------------------------------------------------------------------------------------

### Tujuan produk

Memusatkan data karyawan; meningkatkan keterlacakan penempatan, jadwal dan kehadiran; menyediakan pelaporan kerja berbukti; menstandardisasi seleksi, kontrak dan payroll; serta memberikan akses mandiri dan kanal bantuan bagi karyawan.

### Prioritas scope

P0 -- wajib rilis inti: 11 permintaan klien, fondasi data karyawan/klien/proyek/site, penempatan, autentikasi, approval, notifikasi, audit dan laporan dasar. P1 -- pendukung yang diusulkan: cuti/izin, lembur, reimbursement, aset, training, offboarding dan analitik lanjutan. Cuti dan lembur dapat menjadi P0 jika diperlukan sebagai input payroll. P2 -- opsional: portal klien, billing/invoice, integrasi eksternal dan aplikasi mobile native.

Di luar scope awal: ERP/akuntansi penuh, transfer bank langsung, tanda tangan elektronik tersertifikasi dan integrasi portal kerja eksternal, kecuali disepakati kemudian.


## D03 / Fondasi HR dan penempatan

### FR-01 · P0 \| Employee & Organization

Pengguna: HR General, HR Manager, Employee

Kebutuhan: Kelola ID unik, profil, jabatan, unit, status kerja, dokumen, kontak, rekening dan hubungan atasan; import/export terkontrol; profil mandiri.

Aturan bisnis: Pisahkan identitas, hubungan kerja, layanan dan penempatan; perubahan sensitif melalui approval; histori bertanggal efektif.

Kriteria penerimaan: Impor menolak duplikat dan menampilkan kesalahan per baris; perubahan profil tercatat; pegawai hanya mengakses data sendiri.

### FR-02 · P0 \| Client, Project, Site & Assignment

Pengguna: HR, Operations, Supervisor

Kebutuhan: Master klien, proyek, kebutuhan personel, site, PIC, lokasi/geofence, periode penempatan, mutasi dan histori.

Aturan bisnis: Satu identitas karyawan dapat memiliki riwayat penempatan; penempatan simultan hanya jika kebijakan mengizinkan; validasi tanggal dan konflik.

Kriteria penerimaan: Mutasi mempertahankan histori absensi/gaji lama; dashboard menunjukkan kebutuhan, jumlah ditempatkan dan kekurangan tenaga per proyek.

### FR-03 · P0 \| Identity, Permission & Approval

Pengguna: Super Admin, seluruh pengguna

Kebutuhan: Login, reset password, MFA admin, role, permission, scope, inbox approval, notifikasi dan audit.

Aturan bisnis: Default deny; perubahan akses tercatat; approval dapat dikonfigurasi per jenis transaksi dan scope; akun nonaktif tidak dapat login.

Kriteria penerimaan: Uji akses lintas role dan site ditolak; approval mencatat aktor, waktu, keputusan dan alasan; akun dinonaktifkan segera kehilangan akses.


## D04 / Absensi dan shift

### FR-04 · P0 · R01 \| Absensi online

Pengguna: Employee, Supervisor, Attendance Admin

Kebutuhan: Clock in/out via web mobile, timestamp server, GPS, selfie jika diwajibkan, geofence, riwayat, koreksi, approval dan export.

Aturan bisnis: Validasi sesuai shift dan site aktif; kebijakan mobile/fixed site dapat berbeda; lokasi hanya saat absensi; anomali ditandai, bukan otomatis dianggap fraud; cegah event ganda.

Kriteria penerimaan: Absensi valid tersimpan sekali; di luar radius mengikuti aturan tolak/exception; izin GPS gagal menampilkan opsi koreksi; shift lintas tengah malam dihitung sebagai satu jadwal kerja.

### FR-05 · P0 · R02 \| Shift Scheduler

Pengguna: Operations, Attendance Admin, Supervisor, Employee

Kebutuhan: Template shift, jadwal harian per individu/divisi/site, rotasi, shift malam, libur, bulk assignment, import Excel, publikasi dan histori.

Aturan bisnis: Jadwal individu mengalahkan default grup jika sah; jadwal overlap ditolak; versi jadwal yang telah berlaku disimpan; perubahan jadwal terpublikasi memicu notifikasi.

Kriteria penerimaan: Dua karyawan dalam divisi sama dapat memiliki jadwal berbeda; shift 22.00--06.00 tercatat benar; jadwal yang bentrok ditolak; employee melihat jadwal terakhir terpublikasi.

### Alur dan exception

Admin membuat template → menetapkan jadwal → publikasi → employee absensi → supervisor memvalidasi exception → rekap terkunci untuk payroll. Perubahan setelah cut-off masuk jalur koreksi resmi. Kebijakan toleransi terlambat, offline, jam istirahat, timezone site dan lokasi mobile masih perlu disepakati.


## D05 / Laporan kerja dan KPI

### FR-06 · P0 · R03 \| Work Report & Photo Evidence

Pengguna: Employee, Supervisor, Operations

Kebutuhan: Template laporan dinamis (teks, angka, pilihan, checklist, foto); assignment template per pekerjaan/proyek; draft, submit, revisi, approval, export dan histori.

Aturan bisnis: Field wajib sesuai versi template; foto disimpan privat; batas jenis/ukuran file dikonfigurasi; laporan yang disetujui hanya dapat diubah melalui revisi tercatat.

Kriteria penerimaan: SPG dapat mengirim angka penjualan dan beberapa foto; cleaning dapat mengirim checklist; laporan tanpa foto wajib ditolak; supervisor hanya melihat scope sendiri; versi lama tetap dapat dibaca.

### FR-07 · P0 · R04 \| KPI & Performance

Pengguna: HR, Performance Admin, Supervisor, Employee

Kebutuhan: Template KPI, target individu, periode, bobot, sumber nilai manual/otomatis dari absensi dan laporan, review, feedback dan publikasi hasil.

Aturan bisnis: Bobot total 100%; formula dan batas nilai terdokumentasi; data yang belum lengkap ditandai; perubahan bobot memiliki versi; hasil tidak otomatis menjadi potongan gaji.

Kriteria penerimaan: KPI berbobot dihitung sesuai konfigurasi; indikator kosong tidak diam-diam dianggap nol; supervisor menyetujui hasil; employee melihat hasil sendiri setelah publikasi.

### Contoh template (usulan)

  -------------------------------------------------------------------------------------------------
  Pekerjaan               Laporan                           KPI potensial
  ----------------------- --------------------------------- ---------------------------------------
  SPG / Beauty Advisor    Penjualan, stok, foto display     Target penjualan, kualitas laporan

  Security                Patroli, kejadian, serah terima   Kehadiran, kepatuhan SOP

  Cleaning                Checklist, foto sebelum/sesudah   Kualitas kebersihan, ketepatan tugas

  Driver / Merchandiser   Perjalanan / kunjungan outlet     Penyelesaian tugas, ketepatan laporan
  -------------------------------------------------------------------------------------------------


## D06 / Payroll dan tax

### FR-08 · P0 · R05 \| Payroll Engine

Pengguna: Payroll Staff, Payroll Manager, Tax, Finance, Employee

Kebutuhan: Struktur gaji individu, komponen tetap/variabel, periode, cut-off, prorata, lembur, insentif, BPJS, PPh 21, adjustment, approval, slip digital dan export pembayaran.

Aturan bisnis: Nominal dan formula bertanggal efektif; payroll menggunakan snapshot input yang tervalidasi; penghitungan ulang sebelum approval dapat diaudit; setelah lock, koreksi melalui adjustment/reversal terotorisasi.

Kriteria penerimaan: Dua pegawai dengan komponen berbeda menghasilkan slip berbeda; hasil cocok dengan contoh payroll klien; payroll ganda untuk periode yang sama dicegah; slip hanya terlihat setelah publish.

### FR-09 · P0 · R11 \| Tax & Benefit

Pengguna: Tax, Payroll, HR Benefit

Kebutuhan: Kelola status pajak, komponen pajak/BPJS, kalkulasi, rekonsiliasi dan dokumen/ekspor sesuai kebutuhan klien.

Aturan bisnis: Aturan legal diverifikasi saat implementasi; parameter dan versi formula disimpan; data pajak/rekening bersifat terbatas.

Kriteria penerimaan: Perhitungan cocok dengan test case yang disahkan tim Tax; perubahan aturan tidak mengubah periode terkunci; ekspor hanya tersedia untuk role berwenang.

### Workflow payroll

Cut-off → validasi data → kalkulasi draft → review Tax → approval Payroll Manager → Finance memproses pembayaran → publish slip → lock periode. Status pembayaran dicatat terpisah dari status approval.

### Dependensi dan batasan

Formula gaji, THR, BPJS, pajak, prorata, lembur, potongan dan pembulatan belum diberikan. Tidak ada tarif atau formula legal yang diasumsikan final. Integrasi bank dan pelaporan pajak elektronik merupakan opsi terpisah.


## D07 / Career portal dan seleksi

### FR-10 · P0 · R06 \| Public Career Portal

Pengguna: Pelamar, Recruitment Staff

Kebutuhan: Publikasi lowongan, pencarian/filter, registrasi, profil pelamar, upload CV, formulir lamaran, status, jadwal seleksi dan notifikasi.

Aturan bisnis: Hanya lowongan aktif dipublikasikan; dokumen diminta bertahap; satu aplikasi aktif per kandidat/lowongan sesuai aturan; pelamar hanya melihat data sendiri.

Kriteria penerimaan: Pelamar dapat mengirim lamaran dan mendapat nomor referensi; lowongan ditutup tidak menerima lamaran baru; file tidak valid ditolak; status internal sensitif tidak tampil publik.

### FR-11 · P0 · R09 \| Recruitment & ATS

Pengguna: Recruitment Staff/Manager, Operations, HR

Kebutuhan: Manpower request, lowongan, screening, shortlist, interview, assessment, scoring, offering, keputusan, talent pool, hiring dan onboarding.

Aturan bisnis: Tahapan dapat dikonfigurasi; keputusan manusia dan alasan tercatat; kandidat ditolak dapat diproses ulang sesuai kebijakan; konversi kandidat ke employee idempotent.

Kriteria penerimaan: Recruiter dapat memindahkan kandidat antar tahap dengan histori; jadwal interview terkirim; kandidat hired hanya membuat satu identitas employee; data relevan terbawa tanpa input ulang.

## Lifecycle rekrutmen

Permintaan manpower → approval → lowongan → lamaran → screening → interview/assessment → offering → hiring → kontrak → onboarding → penempatan. Tahapan dapat berbeda untuk setiap jenis layanan; keputusan penerimaan bukan hasil skor otomatis semata.


## D08 / Kontrak dan helpdesk

### FR-12 · P0 · R07 \| Automatic Contract Generator

Pengguna: HR General, HR Manager, Employee

Kebutuhan: Template PKWT/PKWTT sesuai kebijakan, placeholder data karyawan, jabatan, lokasi, gaji, tanggal, nomor; preview, generate PDF/DOCX, approval, penyimpanan dan pengingat.

Aturan bisnis: Template berversi dan disetujui; field kosong wajib memblokir finalisasi; dokumen final immutable; status draft/approved/sent/signed/expired terpisah.

Kriteria penerimaan: Kontrak terisi otomatis dari data yang benar; nomor unik; hasil dapat diunduh sesuai izin; kontrak belum ditandatangani tidak ditandai signed; pengingat muncul sebelum berakhir sesuai konfigurasi.

### FR-13 · P0 · R08 \| Employee Helpdesk

Pengguna: Employee, Customer Service, HR, Payroll, Tax, Operations, IT

Kebutuhan: Tiket, kategori, prioritas, lampiran, percakapan, routing, assignment, SLA, eskalasi, resolusi, reopen dan penilaian layanan.

Aturan bisnis: Tiket rahasia dibatasi; routing berdasarkan kategori/scope; histori komunikasi tidak dihapus sembarangan; SLA dan jam layanan dapat dikonfigurasi.

Kriteria penerimaan: Tiket gaji masuk antrean Payroll; employee memantau dan membalas tiket sendiri; tiket terlambat ditandai; user tidak berwenang tidak dapat membuka tiket rahasia.

### FR-14 · P0 · R10/R11 \| Portal dan dashboard

Employee: absensi, jadwal, laporan, KPI, slip, kontrak, tiket, profil dan inbox. Management: dashboard, modul sesuai permission, approval, export dan audit. Career: lowongan, aplikasi dan status. UAT: navigasi menyesuaikan role, akses langsung via API tetap ditolak; dashboard hanya menampilkan data dalam scope.


## D09 / Kebutuhan nonfungsional dan data

  ----------------------------------------------------------------------------------------------------------------------------------------------------------------------
  ID / Area                           Kebutuhan dan uji penerimaan
  ----------------------------------- ----------------------------------------------------------------------------------------------------------------------------------
  NFR-01 Security                     HTTPS, password hashing, MFA admin, server-side authorization, session revocation. Uji akses lintas akun dan role.

  NFR-02 Privacy                      Minimasi NIK, GPS, foto, CV dan rekening; storage privat, akses tercatat, retensi dan penghapusan sesuai kebijakan serta hukum.

  NFR-03 File upload                  Validasi ukuran, MIME dan ekstensi, pemindaian malware, URL akses terbatas; file berbahaya ditolak.

  NFR-04 Reliability                  Transaksi payroll/konversi kandidat idempotent; backup terenkripsi; uji restore. RPO/RTO disepakati.

  NFR-05 Performance                  Usulan target p95 halaman inti ≤ 2 detik di beban yang disepakati, tidak termasuk upload/pekerjaan batch; benchmark sebelum UAT.

  NFR-06 Usability                    Responsive, mobile-first employee/career; pesan validasi jelas, akses keyboard dan label form; uji perangkat nyata.

  NFR-07 Observability                Log error, monitoring, audit event tanpa membocorkan rahasia; alert kegagalan batch.

  NFR-08 Availability                 Target awal usulan 99,5% per bulan; definisi downtime dan kapasitas disepakati.
  ----------------------------------------------------------------------------------------------------------------------------------------------------------------------

### Entitas data konseptual

User, Role, Permission, DataScope, Employee, Employment, Service, Department, Position, Client, Project, Site, Assignment, ManpowerRequest, ShiftTemplate, ShiftSchedule, AttendanceEvent, Approval, ReportTemplate/Version, WorkReport, Attachment, KPI/Score, SalaryStructure/Component, PayrollPeriod/Run/Item, TaxProfile, Vacancy, Applicant, Application, SelectionStage, ContractTemplate/Contract, Ticket/Message, Notification dan AuditEvent.

Relasi penting: Employee 1:N Assignment dan Employment; Client 1:N Project; Project N:M Site bila lokasi dipakai bersama; Employee 1:N ShiftSchedule; Application menghubungkan Applicant dan Vacancy. Semua relasi final ditentukan di ERD.


## D10 / Roadmap, UAT dan metrik

  ----------------------------------------------------------------------------------------------------------------
  Fase                                Deliverable / exit gate
  ----------------------------------- ----------------------------------------------------------------------------
  1 -- Foundation                     Login, RBAC, master HR, klien, proyek, site, penempatan; uji isolasi data.

  2 -- Workforce                      Shift, absensi, koreksi, approval; uji shift malam dan multi-site.

  3 -- Performance                    Report builder, foto, KPI; uji template per layanan dan formula.

  4 -- Hiring                         Career, ATS, kontrak, onboarding; uji end-to-end kandidat ke employee.

  5 -- Payroll                        Gaji individu, Tax/BPJS, slip dan lock; parallel run dengan data klien.

  6 -- Employee services              Helpdesk, dashboard, notifikasi, UAT lintas portal, migrasi dan go-live.

  7 -- Enhancement                    P1/P2 sesuai persetujuan dan backlog.
  ----------------------------------------------------------------------------------------------------------------

### Traceability requirement klien

  ----------------------------------------------------------------------------
  Requirement                              Referensi
  ---------------------------------------- -----------------------------------
  R01 Absensi; R02 Shift individu          FR-04, FR-05

  R03 Laporan foto; R04 KPI                FR-06, FR-07

  R05 Gaji berbeda; R06 Portal lamaran     FR-08/09, FR-10

  R07 Kontrak; R08 Customer service        FR-12, FR-13

  R09 Seleksi; R10 Portal karyawan/admin   FR-11, FR-14

  R11 Role Tax/Payroll/Recruitment/HR      FR-03, FR-09, FR-14; matriks role
  ----------------------------------------------------------------------------

### Metrik keberhasilan (target TBD)

Persentase absensi valid terhadap absensi terjadwal; ketepatan laporan kerja terhadap laporan wajib; waktu dari lamaran hingga hiring; tingkat selisih payroll terhadap baseline sah; waktu pembuatan kontrak; persentase tiket selesai dalam SLA. Baseline dan target ditetapkan bersama klien.

Gate rilis: seluruh P0 lulus UAT, tidak ada defect kritis atau akses tidak sah, hasil parallel payroll disetujui, restore diuji, SOP dan pelatihan tersedia.


# F. Aturan bisnis dan workflow V1.2

Status: usulan untuk validasi klien. Semua ID, prioritas dan acceptance criteria V1.1 tetap berlaku. Bagian ini memperjelas perilaku, bukan mengubah scope atau menyatakan SOP resmi. Bila ada konflik, catat change request dan minta persetujuan pemilik proses sebelum implementasi.

## F.1 / Aturan lintas modul

**BR-01 Identitas ---** Satu employee ID untuk satu identitas karyawan; perubahan penempatan tidak membuat profil baru. Duplikasi kandidat diperiksa sebelum konversi.

**BR-02 Effective dating ---** Perubahan shift, lokasi, struktur gaji, kebijakan dan atasan memiliki tanggal mulai/akhir; transaksi historis memakai versi yang berlaku saat kejadian.

**BR-03 Otorisasi ---** Tolak secara default; cek role, aksi, scope dan field di server pada setiap baca, ubah dan ekspor. Hak lintas scope hanya dengan izin eksplisit.

**BR-04 Approval ---** Pembuat transaksi tidak menyetujui transaksi sendiri bila pemisahan tugas diwajibkan. Simpan snapshot workflow, keputusan, alasan dan waktu.

**BR-05 Konsistensi ---** Gunakan identitas transaksi unik untuk retry; perubahan status atomik; cegah dua persetujuan atau pembayaran dari retry yang sama.

**BR-06 Waktu ---** Simpan waktu absolut dan zona site; tanggal kerja shift malam mengikuti jadwal yang dimulai. WIB/WITA/WIT mengikuti lokasi kerja, bukan perangkat.

**BR-07 Privasi ---** Foto dan dokumen privat, tautan berumur pendek, akses tercatat; jangan melacak lokasi secara kontinu tanpa kebutuhan yang disahkan.

**BR-08 Penguncian ---** Data periode payroll terkunci tidak diedit langsung. Koreksi setelah cut-off melalui adjustment atau pembukaan ulang terkendali sesuai SOP.

**BR-09 Notifikasi ---** Kegagalan notifikasi tidak membatalkan transaksi sah. Retry terbatas dan catat status pengiriman; inbox tetap menjadi sumber status.

**BR-10 Penghapusan ---** Master yang sudah dirujuk dinonaktifkan, bukan dihapus; retensi dan penghapusan data pribadi mengikuti kebijakan yang disahkan.

## F.2 / Siklus tenaga kerja end-to-end

**1. Permintaan ---** Operations membuat kebutuhan tenaga per proyek, posisi, site, kuota dan tanggal. Approval menghasilkan permintaan yang dapat dipenuhi lewat penempatan atau rekrutmen.

**2. Rekrutmen ---** Recruitment membuka lowongan terkait kebutuhan, menerima lamaran, melakukan screening, interview dan assessment; keputusan hiring dicatat.

**3. Kontrak dan onboarding ---** HR membuat profil dari kandidat diterima, memvalidasi dokumen dan menghasilkan kontrak dari template disahkan. Aktivasi mengikuti checklist, tanda tangan dan tanggal mulai.

**4. Penempatan ---** Operations menetapkan site, posisi, supervisor dan periode; scheduler menerbitkan shift. Data penempatan efektif menjadi dasar validasi absensi dan laporan.

**5. Operasional ---** Employee melakukan clock in/out, laporan kerja, pengajuan cuti/lembur dan tiket bantuan. Supervisor memeriksa transaksi; data approved menjadi input KPI dan payroll sesuai aturan.

**6. Penggajian ---** Payroll mengunci input periode, menghitung per karyawan, Tax memeriksa pajak, approver memvalidasi, Finance merekonsiliasi pembayaran, slip gaji diterbitkan.

**7. Perubahan atau keluar ---** Mutasi atau perpanjangan mempertahankan histori. Offboarding mengakhiri penempatan, menutup akses dan menyelesaikan kewajiban akhir.

## F.3 / Status approval bersama

Draft → Submitted → In Review → Approved / Rejected / Returned. Returned → Draft (revisi) → Submitted. Cancelled hanya oleh pihak berwenang sebelum titik final; keputusan final dikoreksi melalui transaksi baru atau prosedur reversal. Setiap transisi memerlukan aktor, waktu, alasan jika ditolak/dikembalikan, dan versi transaksi. Dua approver bersamaan tidak boleh menyebabkan keputusan ganda.


# H. Formula dan integrasi kritis

## H.1 / Absensi, shift dan KPI

**Durasi kerja ---** Durasi aktual = waktu keluar − waktu masuk − istirahat yang sah. Shift lintas tengah malam menggunakan interval datetime lengkap. Toleransi keterlambatan, rounding, break dan definisi absen TBD.

**Keterlambatan ---** Contoh usulan: max(0, waktu masuk − awal shift − toleransi). Jangan menerapkan pemotongan gaji dari keterlambatan tanpa aturan resmi.

**KPI ---** Untuk indikator higher-is-better dengan target positif, contoh skor = aktual/target × 100; batas skor, indikator lower-is-better, target nol, missing data dan pembulatan harus ditetapkan. Total = Σ(bobot × skor)/100; bobot total 100%. Contoh 40% × 84 + 20% × 95 + 15% × 90 + 15% × 100 + 10% × 85 = 89,6.

**Manpower ---** Shortage = max(0, kuota disahkan − jumlah assignment aktif unik yang memenuhi posisi/site). Fulfillment = jumlah terpenuhi/kuota × 100%; kuota nol ditampilkan N/A.

## H.2 / Payroll dan kontrak

**Payroll ---** Gross = Σ komponen pendapatan; take-home pay = gross − Σ potongan pekerja. Kontribusi pemberi kerja disimpan terpisah. Prorata, lembur, THR, PPh 21, BPJS dan pembulatan mengikuti kebijakan dan regulasi yang divalidasi; tidak ada tarif legal yang dikunci dalam PRD ini.

**Contoh dummy ---** A: gaji 4.500.000 + tunjangan 500.000 + lembur 350.000 + insentif 200.000 − potongan 300.000 = 5.250.000. B: gaji 5.000.000 + tunjangan 250.000 − potongan 200.000 = 5.050.000. Angka bukan tarif resmi.

**Snapshot ---** Payroll run menyimpan versi komponen, parameter tax/benefit, input approved, tanggal cut-off dan hasil. Adjustment terhubung ke run asal; approval ulang sebelum bayar.

**Kontrak ---** Generate mengambil snapshot identitas, jabatan, nominal, lokasi, periode dan penandatangan. Nomor kontrak unik; dokumen final immutable. Template dan syarat tanda tangan divalidasi HR/legal.

## H.3 / Kontrak integrasi antar modul

**MAN → ATS ---** Approved manpower request menyediakan ID kebutuhan, posisi, site, kuota, periode; hiring memperbarui pipeline, assignment aktif memperbarui fulfillment.

**ATS → ONB → CTR ---** Hiring approved menghasilkan employee draft sekali; contract generated memakai data terverifikasi; Signed/Active dan checklist menjadi prasyarat aktivasi sesuai SOP.

**ASN → SHF → ATT ---** Assignment dan roster published memasok site, timezone dan interval kerja; clock event menyimpan referensi versi jadwal.

**ATT / LEV / OVT → PAY ---** Hanya transaksi tervalidasi yang masuk snapshot cut-off. Exception belum selesai muncul pada daftar review, bukan otomatis nol atau potongan.

**FRM → WRK → KPI → PER ---** Report menyimpan template version; hanya approved sebagai sumber KPI; evaluasi final menyimpan snapshot dan dipublikasikan setelah approval.

**KPI → PAY ---** Hanya insentif yang dikonfigurasi dan approved yang masuk payroll; skor tidak otomatis mengurangi gaji.

**PAY ↔ TAX / BEN → Finance / ESS ---** Komponen dan hasil review dipertukarkan per employee/periode; pembayaran punya referensi unik; slip final hanya milik employee terkait.

**HLP → Admin ---** Routing memakai kategori, scope dan confidentiality; penyelesaian tiket tidak langsung mengubah data payroll/kontrak tanpa transaksi berwenang.

**Semua modul → APR / NTF / AUD ---** Event transaksi memiliki ID, aktor, waktu, scope dan versi; approval memakai snapshot; notifikasi tidak berisi nominal atau dokumen sensitif.


# I. Validasi, UAT dan keputusan terbuka

## I.1 / Skenario integrasi wajib

**E2E-01 ---** Permintaan tenaga approved → lowongan → kandidat hired → kontrak signed → onboarding → assignment aktif. Harus satu ID employee dan kuota terhitung tepat.

**E2E-02 ---** Shift malam dan mutasi efektif: clock out esok hari tetap terhubung shift asal; histori site lama tetap ada.

**E2E-03 ---** SPG submit laporan dengan foto; upload gagal tidak membuat status submitted; approval memasok KPI; revisi mengubah versi, bukan histori.

**E2E-04 ---** Dua gaji berbeda, absensi dan lembur tervalidasi, tax review, approval, pembayaran dan slip. Retry tidak menggandakan pembayaran; koreksi sesudah close melalui adjustment.

**E2E-05 ---** HR, Tax, Payroll, Operations dan employee menguji akses negatif lintas role, site dan field; unduh langsung dan ekspor juga ditolak.

**E2E-06 ---** Tiket gaji dan tiket rahasia masuk antrean berbeda; eskalasi SLA, balasan, resolve, reopen; staf tanpa scope tidak melihat isi.

**E2E-07 ---** Backup restore pada lingkungan uji; cocokkan transaksi, file, audit log dan akses; dokumentasikan RPO/RTO aktual untuk dibandingkan target yang disepakati.

## I.2 / Release gate

P0: semua 11 requirement klien terhubung ke ID V1.1 dan skenario V1.2; UAT positif/negatif lulus, tidak ada defect kritis terbuka, formula payroll diverifikasi menggunakan data uji yang disahkan, kontrol akses dan pemulihan diuji. P1/P2 hanya masuk rilis bila disetujui. Hasil UAT belum tersedia.

## I.3 / Decision register dan persetujuan

**DEC-01 • HR / Operations ---** Struktur organisasi, definisi employee aktif, hierarki supervisor, multi-assignment, SOP mutasi.

**DEC-02 • Operations / HR ---** Radius, selfie, toleransi, offline, zona waktu, kebijakan mobile dan precedence shift; istirahat dan aturan kerja malam.

**DEC-03 • Operations / Performance ---** Template laporan per 19 layanan, frekuensi, jumlah foto, bobot KPI, target, data hilang dan insentif.

**DEC-04 • Payroll / Tax / Finance ---** Komponen per orang, periode cut-off, prorata, rounding, THR, BPJS, PPh 21, aturan lembur, settlement, pembayaran dan koreksi.

**DEC-05 • Recruitment / HR ---** Tahapan seleksi, rubrik, persetujuan hiring, syarat dokumen, retensi pelamar.

**DEC-06 • HR / Legal ---** Template PKWT/PKWTT, penomoran, signatory, tanda tangan, masa berlaku, pengingat dan arsip.

**DEC-07 • Employee Relations ---** Kategori tiket, akses rahasia, SLA, jam layanan, eskalasi dan kriteria close/reopen.

**DEC-08 • Management / IT ---** Role matrix rinci, scope dan field permission, MFA, retensi, volume transaksi, target performa, backup dan pemulihan.

**DEC-09 • Sponsor ---** Scope P1/P2, integrasi bank/e-sign, Client Portal dan billing, prioritas rollout serta acceptance owner.

Seluruh DEC berstatus OPEN. Pemilik proses merupakan usulan, bukan penunjukan resmi. Catat keputusan, tanggal efektif, approver dan ID requirement terdampak sebelum baseline V2.0. V1.3 berikutnya memperinci page requirements, user journey dan matriks hak akses per aksi/field.


# J. Information architecture & portal navigation

Seluruh tambahan V1.3 adalah usulan desain produk, bukan SOP resmi atau audit antarmuka Talenta. ID fitur A--I tetap berlaku. UI tidak mengubah status, formula, atau prioritas rilis yang telah didefinisikan.

  ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Portal**              **Navigasi utama**                                                                                                                                         **Pola akses**
  ----------------------- ---------------------------------------------------------------------------------------------------------------------------------------------------------- ----------------------------------------------------------------------------------------
  Management              Dashboard; Inbox; People & Organization; Clients & Projects; Time; Work & KPI; Recruitment; Compensation; HR Administration; Helpdesk; Reports; Settings   Desktop responsive; sidebar sesuai izin; filter scope persisten per sesi.

  Employee                Home; Attendance; Schedule; Work Report; Requests; KPI; Payroll & Tax; Contracts; Helpdesk; Profile; Inbox                                                 Mobile-first; menu bawah Home, Activity, Inbox, Profile; fitur lain dari quick access.

  Career                  Jobs; Job Detail; Apply; My Applications; Profile                                                                                                          Lowongan publik; akun pelamar untuk lamaran dan status sendiri.

  Client (P2)             Overview; Manpower; Site Monitoring; Feedback                                                                                                              Hanya proyek yang disetujui; tidak menampilkan gaji atau dokumen personal.
  ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

## J.1 / Navigasi dan deep link

Gunakan breadcrumb pada halaman admin, judul halaman unik, tombol kembali yang mempertahankan filter, URL detail berbasis ID opaque, dan notifikasi yang membuka transaksi terkait setelah pemeriksaan izin. Jika scope berubah, reset filter yang tidak sah. Menu tersembunyi bukan pengganti otorisasi backend. Akses tanpa izin menampilkan halaman 403 generik; objek di luar scope dapat memakai 404 untuk mencegah enumerasi.

## J.2 / Dashboard menurut persona

  ----------------------------------------------------------------------------------------------------------------------------
  **Persona**               **Kartu / antrean utama**                               **Drill-down**
  ------------------------- ------------------------------------------------------- ------------------------------------------
  Management                Headcount, fulfillment, kehadiran, KPI agregat          Proyek / layanan / wilayah; data agregat

  HR General / Manager      Kontrak jatuh tempo, profil pending, cuti               Karyawan dan pengajuan yang ditugaskan

  Operations / Supervisor   Shift kosong, absensi anomali, laporan belum review     Site, tim, jadwal dan laporan

  Recruitment               Vacancy aktif, kandidat per tahap, interview            Pipeline per lowongan

  Payroll / Tax / Finance   Periode aktif, anomali, review pajak, pembayaran        Batch atau transaksi sesuai fungsi

  Helpdesk                  Tiket baru, SLA, eskalasi                               Antrean kategori yang berwenang

  Employee                  Shift hari ini, clock in/out, tugas, status pengajuan   Data sendiri

  Applicant / Client        Status lamaran / fulfillment proyek                     Data sendiri / proyek sendiri
  ----------------------------------------------------------------------------------------------------------------------------


# G/K. Modul: spesifikasi, workflow dan halaman

Urutan mengikuti indeks. Setiap modul: subfitur + acceptance criteria (V1.1), aturan/workflow/exception/UAT (V1.2), halaman (V1.3).


## [AUTH] Authentication & Authorization

**P0** · SYS · Baseline FR-03 · Aktor: Semua pengguna; Super Admin. · Dependensi: Role dan audit.


Subfitur:
- **AUTH-001** Registrasi dan aktivasi — Akun terhubung identitas yang tepat; token kedaluwarsa ditolak.
- **AUTH-002** Login dan logout — Kredensial valid membuat sesi; akun nonaktif ditolak.
- **AUTH-003** Reset password — Token sekali pakai; sesi lama dicabut.
- **AUTH-004** MFA admin — Login administratif memerlukan faktor kedua.


**BR-AUTH:** Aktivasi token sekali pakai; akun admin MFA; reset mencabut sesi lama.  
**WF-AUTH:** Invited → Active → Suspended/Revoked; login valid membuat sesi, logout mengakhirinya.  
**EX-AUTH:** Token kedaluwarsa atau akun nonaktif ditolak tanpa membocorkan identitas; batasi percobaan.  
**UAT-AUTH:** Reset token dipakai dua kali: percobaan kedua gagal; sesi lama tidak berlaku.  


**Halaman:** UI-AUTH-01 · portal M/E/C/CL · rute `/auth`

- Data & filter: Email atau ID, password, OTP, status sesi
- Aksi utama: Masuk, aktivasi, reset, keluar
- Validasi & state khusus: Jangan membocorkan apakah akun terdaftar; OTP tidak tampil pada log.


## [DASH] Dashboard Management

**P0** · TAL, REQ10 · Baseline FR-14 · Aktor: Management; Employee. · Dependensi: Employee, attendance, approval.


Subfitur:
- **DASH-001** Executive overview — Jumlah aktif, site dan kehadiran mengikuti filter serta scope.
- **DASH-002** Employee home — Jadwal hari ini dan status absensi sendiri ditampilkan.
- **DASH-003** Inbox ringkas — Jumlah pengajuan tertunda sesuai kewenangan.
- **DASH-004** Drill-down — Kartu membuka daftar dengan filter yang sama.


**BR-DASH:** Agregasi mengikuti scope dan timestamp sumber; definisi aktif berdasar tanggal efektif.  
**WF-DASH:** Pilih periode/filter → agregasi → drill-down dengan filter yang sama.  
**EX-DASH:** Data belum tersedia ditampilkan sebagai belum tersedia, bukan nol palsu.  
**UAT-DASH:** Supervisor site A tidak melihat angka atau detail site B.  


**Halaman:** UI-DASH-01 · portal M/E · rute `/dashboard`

- Data & filter: Periode, layanan, wilayah, site, kartu ringkasan
- Aksi utama: Filter, drill-down, buka inbox
- Validasi & state khusus: Jumlah kartu konsisten dengan daftar; employee hanya data sendiri.


## [EMP] Employee Management

**P0** · TAL, SMS · Baseline FR-01 · Aktor: HR General; Employee. · Dependensi: Organization, placement, identity.


Subfitur:
- **EMP-001** Employee directory — Cari/filter status, layanan dan site; data di luar scope tidak muncul.
- **EMP-002** Profil — ID unik, biodata, rekening dan dokumen; field sensitif dibatasi.
- **EMP-003** Import — Preview dan validasi per baris; duplikat ditolak.
- **EMP-004** Perubahan profil — Permintaan perubahan sensitif menunggu approval dan menyimpan histori.


**BR-EMP:** ID unik; perubahan rekening/identitas sensitif perlu verifikasi; import menggunakan preview.  
**WF-EMP:** Draft profil → validasi → Active → Inactive; perubahan profil Submitted → Approved/Rejected.  
**EX-EMP:** Baris import duplikat atau invalid ditolak dengan alasan; baris valid mengikuti pilihan commit yang disahkan.  
**UAT-EMP:** Mutasi tidak membuat ID baru; perubahan rekening pending tidak masuk payroll.  


**Halaman:** UI-EMP-01 · portal M/E · rute `/people/employees`

- Data & filter: ID, nama, status, layanan, site, tab profil/dokumen/rekening
- Aksi utama: Cari, tambah, edit, import, ajukan perubahan
- Validasi & state khusus: Masking rekening dan identitas; preview import per baris.


## [ORG] Organization Management

**P0** · TAL, SMS · Baseline FR-01 · Aktor: HR General; HR Manager. · Dependensi: Employee, approval.


Subfitur:
- **ORG-001** Master unit — Bedakan departemen internal dan kelompok layanan.
- **ORG-002** Jabatan — Kode unik serta hubungan unit dan level.
- **ORG-003** Atasan — Cegah siklus hierarki dan simpan tanggal efektif.
- **ORG-004** Bagan organisasi — Tampilkan struktur sesuai scope dan periode.


**BR-ORG:** Unit dan jabatan efektif; atasan tidak boleh membentuk siklus hierarki.  
**WF-ORG:** Draft unit → Active → Inactive; perubahan atasan berlaku pada tanggal efektif.  
**EX-ORG:** Unit yang masih dirujuk tidak dihapus; approval berjalan mempertahankan snapshot.  
**UAT-ORG:** A menjadi atasan B lalu B menjadi atasan A: ditolak.  


**Halaman:** UI-ORG-01 · portal M · rute `/people/organization`

- Data & filter: Unit, jabatan, parent, atasan, tanggal efektif
- Aksi utama: Tambah, ubah, lihat bagan
- Validasi & state khusus: Tolak siklus hierarki; tampilkan histori efektif.


## [CLI] Client Management

**P0** · SMS · Baseline FR-02 · Aktor: Operations; HR. · Dependensi: Project, placement.


Subfitur:
- **CLI-001** Client directory — Kode unik, nama, status dan PIC.
- **CLI-002** Profil klien — Kontak dan dokumen kerja sama terbatas.
- **CLI-003** Status klien — Nonaktif mencegah proyek baru tanpa menghapus histori.
- **CLI-004** Ringkasan — Daftar proyek aktif dan tenaga ditempatkan sesuai scope.


**BR-CLI:** Kode klien unik; status tidak menghapus histori proyek.  
**WF-CLI:** Draft → Active → Inactive; penutupan memeriksa proyek aktif.  
**EX-CLI:** Klien dengan proyek berjalan tidak dinonaktifkan tanpa penyelesaian atau override resmi.  
**UAT-CLI:** Klien inactive tidak bisa menerima proyek baru; histori tetap muncul.  


**Halaman:** UI-CLI-01 · portal M · rute `/clients`

- Data & filter: Kode, nama, PIC, status, proyek aktif
- Aksi utama: Tambah, edit, nonaktif, buka proyek
- Validasi & state khusus: Tampilkan dampak proyek aktif sebelum nonaktif.


## [PRO] Project Management

**P0** · SMS · Baseline FR-02 · Aktor: Operations Manager. · Dependensi: Client, site, manpower.


Subfitur:
- **PRO-001** Proyek — Tautkan klien, jenis layanan, periode, PIC dan status.
- **PRO-002** Kebutuhan tenaga — Simpan kuota per posisi dan periode.
- **PRO-003** Site proyek — Tautkan satu atau beberapa lokasi yang diizinkan.
- **PRO-004** Penutupan — Proyek dengan penempatan aktif memerlukan penyelesaian atau mutasi.


**BR-PRO:** Proyek terkait klien, layanan, periode dan kuota; site dapat dipakai beberapa proyek dengan relasi eksplisit.  
**WF-PRO:** Draft → Approved/Active → Closing → Closed.  
**EX-PRO:** Penutupan memeriksa penempatan, permintaan tenaga dan transaksi terbuka.  
**UAT-PRO:** Proyek tertutup tidak menerima assignment baru.  


**Halaman:** UI-PRO-01 · portal M · rute `/projects`

- Data & filter: Klien, layanan, periode, site, kebutuhan tenaga, status
- Aksi utama: Buat, edit, kelola site, tutup
- Validasi & state khusus: Tampilkan penempatan aktif yang menghalangi penutupan.


## [SITE] Work Location Management

**P0** · SMS, REQ01 · Baseline FR-02,04 · Aktor: Operations; Attendance Admin. · Dependensi: Project, attendance.


Subfitur:
- **SITE-001** Master site — Alamat, zona waktu dan PIC.
- **SITE-002** Geofence — Radius dan koordinat tervalidasi; perubahan bertanggal efektif.
- **SITE-003** Lokasi mobile — Kebijakan lokasi alternatif per assignment.
- **SITE-004** Nonaktif site — Cegah jadwal baru; histori tetap terbaca.


**BR-SITE:** Site memiliki zona waktu, alamat, kebijakan lokasi dan radius versi efektif; mobile dapat memakai kebijakan lain.  
**WF-SITE:** Draft → Active → Inactive; perubahan geofence diterbitkan dengan tanggal berlaku.  
**EX-SITE:** GPS tidak akurat atau izin ditolak: jalur koreksi, bukan absensi sukses diam-diam.  
**UAT-SITE:** Perubahan radius hari ini tidak mengubah validasi absensi kemarin.  


**Halaman:** UI-SITE-01 · portal M · rute `/sites`

- Data & filter: Alamat, zona waktu, koordinat, radius, tipe mobile, status
- Aksi utama: Tambah, atur radius, preview peta, nonaktif
- Validasi & state khusus: Validasi koordinat/radius; lokasi tidak otomatis menjadi tracking kontinu.


## [ASN] Employee Placement & Mutation

**P0** · SMS · Baseline FR-02 · Aktor: HR; Operations. · Dependensi: Employee, project, site.


Subfitur:
- **ASN-001** Penempatan — Tautkan employee, proyek, site, posisi dan tanggal.
- **ASN-002** Mutasi — Tutup assignment lama dan buat assignment baru tanpa mengganti ID.
- **ASN-003** Konflik — Tolak penempatan tumpang tindih kecuali diizinkan.
- **ASN-004** Histori — Tampilkan penempatan sesuai tanggal transaksi.


**BR-ASN:** Assignment terkait employee, proyek, site, posisi, supervisor dan interval; konflik jadwal diperiksa.  
**WF-ASN:** Planned → Active → Ended/Cancelled; mutasi menutup assignment lama dan membuat baru.  
**EX-ASN:** Overlap hanya jika kebijakan multi-assignment mengizinkan dan jadwal tidak bertabrakan.  
**UAT-ASN:** Mutasi 1 Desember tidak mengubah payroll atau laporan November.  


**Halaman:** UI-ASN-01 · portal M · rute `/placements`

- Data & filter: Karyawan, klien, proyek, site, jabatan, tanggal mulai/akhir
- Aksi utama: Tempatkan, mutasi, lihat histori
- Validasi & state khusus: Tampilkan konflik jadwal/penempatan sebelum simpan.


## [MAN] Manpower Management

**P0** · SMS · Baseline FR-02,11 · Aktor: Operations; Recruitment. · Dependensi: Project, placement, ATS.


Subfitur:
- **MAN-001** Permintaan tenaga — Posisi, kuota, site, target mulai dan alasan.
- **MAN-002** Approval — Permintaan disetujui sebelum publikasi lowongan.
- **MAN-003** Fulfillment — Hitung kuota dikurangi penempatan aktif yang memenuhi kriteria.
- **MAN-004** Replacement — Catat kebutuhan pengganti tanpa menghitung ganda.


**BR-MAN:** Kuota per posisi/site; hitung assignment aktif unik, bukan jumlah lamaran.  
**WF-MAN:** Draft → Submitted → Approved → Partially Filled/Filled → Closed.  
**EX-MAN:** Kekurangan karena resign membuka replacement terkait kebutuhan asal; overfill perlu izin.  
**UAT-MAN:** Kuota 10, delapan assignment valid: shortage 2; kandidat belum aktif tidak dihitung.  


**Halaman:** UI-MAN-01 · portal M · rute `/manpower`

- Data & filter: Proyek, posisi, target, terisi, kekurangan, status
- Aksi utama: Ajukan, approve, replacement, buka vacancy
- Validasi & state khusus: Tampilkan kebutuhan minus tenaga aktif sesuai periode.


## [ATT] Attendance Management

**P0** · TAL, REQ01 · Baseline FR-04 · Aktor: Employee; Attendance Admin; Supervisor. · Dependensi: Shift, site, approval, payroll.


Subfitur:
- **ATT-001** Clock in/out — Waktu server, GPS dan selfie sesuai policy; retry tidak membuat duplikat.
- **ATT-002** Validasi lokasi — Di luar radius ditolak atau masuk exception sesuai aturan.
- **ATT-003** Koreksi — Ajukan alasan dan bukti; perubahan hanya setelah persetujuan.
- **ATT-004** Rekap — Status hadir, terlambat, tidak lengkap dan cuti dihitung menurut jadwal.
- **ATT-005** Import/export — Preview, error per baris, audit perubahan dan scope.


**BR-ATT:** Waktu server, shift efektif, site dan selfie bila diwajibkan; pasangan masuk/pulang terkait shift ID.  
**WF-ATT:** Clock in → Open → Clock out → Complete → Validated; koreksi melalui approval.  
**EX-ATT:** GPS gagal, di luar radius, duplikat, lupa clock out: tandai exception; offline tidak diasumsikan berhasil.  
**UAT-ATT:** Shift 22--06: clock out besok masuk shift yang sama; retry tidak menambah absensi.  


**Halaman:** UI-ATT-01 · portal M/E · rute `/attendance`

- Data & filter: Tanggal kerja, shift, site, waktu masuk/pulang, GPS, foto, status
- Aksi utama: Clock in/out, koreksi, review, import/export
- Validasi & state khusus: Tampilkan izin kamera/GPS, gagal jaringan, di luar radius, bukti submit dan status validasi.


## [SHF] Advanced Shift Management

**P0** · TAL, REQ02 · Baseline FR-05 · Aktor: Operations; Attendance Admin; Employee. · Dependensi: Employee, assignment, attendance.


Subfitur:
- **SHF-001** Master shift — Jam mulai/akhir, istirahat dan lintas tanggal.
- **SHF-002** Scheduler individu — Dua orang dalam divisi sama dapat berbeda jadwal.
- **SHF-003** Bulk assignment — Terapkan grup lalu override individu; tampilkan konflik.
- **SHF-004** Publish — Employee melihat versi terbit dan mendapat notifikasi perubahan.
- **SHF-005** Rotasi/libur — Kalender mendukung pola serta tanggal pengecualian.


**BR-SHF:** Prioritas usulan: override individu yang diterbitkan \> jadwal tim/site \> template default; konflik dan waktu istirahat divalidasi.  
**WF-SHF:** Draft roster → Validate → Publish → Revised; versi lama tetap tersimpan.  
**EX-SHF:** Shift tumpang tindih atau belum punya assignment: blokir publikasi baris terkait; perubahan retrospektif perlu approval.  
**UAT-SHF:** Override Andi tidak mengubah jadwal Budi; absensi lama memakai versi lama.  


**Halaman:** UI-SHF-01 · portal M/E · rute `/schedules`

- Data & filter: Grid karyawan × tanggal, shift, jam, zona waktu, draft/published
- Aksi utama: Edit sel, bulk, preview, publish, lihat jadwal
- Validasi & state khusus: Individu mengoverride default; konflik dan shift lintas hari ditandai; jadwal employee hanya published.


## [LEV] Leave & Permission

**P1** · TAL, ADD · Baseline FR-03,14 · Aktor: Employee; HR; Supervisor. · Dependensi: Shift, approval, payroll.


Subfitur:
- **LEV-001** Policy — Tipe cuti, saldo dan periode berlaku.
- **LEV-002** Pengajuan — Cek saldo dan jadwal; cegah overlap.
- **LEV-003** Approval — Keputusan mengubah saldo sekali dan muncul di kalender.
- **LEV-004** Rekap — Cuti disetujui dapat menjadi input absensi/payroll.


**BR-LEV:** Saldo dan jenis izin sesuai kebijakan efektif; reservasi saldo pending bila disetujui SOP.  
**WF-LEV:** Draft → Submitted → Approved/Rejected/Cancelled; approval memperbarui saldo dan jadwal.  
**EX-LEV:** Overlap dengan cuti/shift atau saldo kurang: blokir atau eskalasi sesuai kebijakan.  
**UAT-LEV:** Dua pengajuan bersamaan tidak menyebabkan saldo negatif tanpa izin.  


**Halaman:** UI-LEV-01 · portal M/E · rute `/leave`

- Data & filter: Jenis, saldo, tanggal, alasan, lampiran, approver, status
- Aksi utama: Ajukan, batalkan sesuai status, review, approve
- Validasi & state khusus: Saldo dan overlap diperiksa sebelum submit; alasan penolakan terlihat pemohon.


## [OVT] Overtime Management

**P1** · TAL, ADD · Baseline FR-08 · Aktor: Employee; Supervisor; Payroll. · Dependensi: Attendance, shift, payroll.


Subfitur:
- **OVT-001** Pengajuan — Waktu mulai/akhir dan alasan.
- **OVT-002** Validasi — Tandai overlap dengan jadwal dan cek persetujuan.
- **OVT-003** Realisasi — Catat durasi yang disahkan terpisah dari rencana.
- **OVT-004** Export payroll — Hanya lembur valid pada cut-off masuk perhitungan.


**BR-OVT:** Lembur rencana dan realisasi dipisahkan; durasi yang disahkan menjadi input payroll.  
**WF-OVT:** Requested → Approved → Realized → Verified → Exported.  
**EX-OVT:** Realisasi berbeda dari rencana perlu review; jam tanpa verifikasi tidak otomatis dibayar.  
**UAT-OVT:** Lembur ditolak tidak masuk payroll; retry export tidak menggandakan komponen.  


**Halaman:** UI-OVT-01 · portal M/E · rute `/overtime`

- Data & filter: Tanggal, durasi diajukan/aktual, alasan, status
- Aksi utama: Ajukan, validasi, konfirmasi realisasi, export
- Validasi & state khusus: Bedakan estimasi dan realisasi disetujui; tidak otomatis menjanjikan pembayaran.


## [WRK] Work Activity Management

**P0** · SMS, REQ03 · Baseline FR-06 · Aktor: Employee; Supervisor; Operations. · Dependensi: Form builder, storage, KPI.


Subfitur:
- **WRK-001** Laporan harian — Template sesuai assignment dan periode.
- **WRK-002** Foto — Upload beberapa bukti privat; file salah ditolak.
- **WRK-003** Draft/submit — Field wajib diperiksa saat submit.
- **WRK-004** Review/revisi — Supervisor scoped mengembalikan alasan atau menyetujui; histori tetap ada.
- **WRK-005** Rekap — Filter site, jenis laporan, tanggal dan status.


**BR-WRK:** Template berdasarkan pekerjaan/proyek; foto wajib sesuai konfigurasi; report terkait assignment dan tanggal kerja.  
**WF-WRK:** Draft → Submitted → In Review → Approved/Returned/Rejected.  
**EX-WRK:** Upload gagal tetap draft; revisi membuat versi baru; duplikasi laporan diperiksa.  
**UAT-WRK:** SPG upload foto dan penjualan; supervisor hanya melihat site sendiri; laporan returned tidak dihitung KPI final.  


**Halaman:** UI-WRK-01 · portal M/E · rute `/work-reports`

- Data & filter: Template, site, tanggal, field dinamis, foto, catatan, status
- Aksi utama: Draft, upload, submit, review, revisi
- Validasi & state khusus: Progress foto per file; gagal upload bisa diulang; laporan lama mengikuti versi template.


## [FRM] Dynamic Form Builder

**P0** · ADD, REQ03 · Baseline FR-06 · Aktor: Operations; HR. · Dependensi: Work report, storage.


Subfitur:
- **FRM-001** Field builder — Teks, angka, pilihan, checklist, tanggal, foto.
- **FRM-002** Validation — Wajib, rentang angka dan jumlah foto dapat diatur.
- **FRM-003** Assignment — Template berlaku per layanan, proyek atau individu.
- **FRM-004** Versioning — Perubahan template tidak mengubah laporan terdahulu.


**BR-FRM:** Field memiliki tipe, aturan wajib, batas dan versi; template published tidak diedit in-place.  
**WF-FRM:** Draft → Published → Retired; perubahan membuat versi baru.  
**EX-FRM:** Field dihapus pada versi baru tidak menghilangkan nilai laporan lama.  
**UAT-FRM:** Laporan v1 tetap dapat dibaca setelah template v2 terbit.  


**Halaman:** UI-FRM-01 · portal M · rute `/form-templates`

- Data & filter: Nama, field, tipe, required, validasi, versi, assignment
- Aksi utama: Tambah field, reorder, preview, publish, assign
- Validasi & state khusus: Preview mobile; versi published tidak diedit langsung.


## [KPI] KPI Management

**P0** · TAL, REQ04 · Baseline FR-07 · Aktor: Performance Admin; Supervisor; Employee. · Dependensi: Work report, attendance.


Subfitur:
- **KPI-001** Template indikator — Bobot total 100%, unit, arah target dan rumus.
- **KPI-002** Target individu — Periode, nilai target, sumber dan tanggal efektif.
- **KPI-003** Data otomatis — Ambil laporan/absensi yang tervalidasi; data hilang ditandai.
- **KPI-004** Kalkulasi — Hasil dapat direproduksi dengan versi formula yang sama.


**BR-KPI:** Bobot, target, arah indikator, sumber dan periode ditetapkan sebelum evaluasi; data hilang bukan otomatis nol.  
**WF-KPI:** Template → Assigned → Collect → Calculate → Review → Final.  
**EX-KPI:** Target nol atau sumber belum final: status incomplete; override perlu alasan dan audit.  
**UAT-KPI:** Bobot tidak 100% ditolak; perubahan target efektif tidak mengubah hasil final periode lama.  


**Halaman:** UI-KPI-01 · portal M/E · rute `/kpi`

- Data & filter: Periode, indikator, bobot, target, aktual, sumber, skor
- Aksi utama: Buat template, assign target, hitung, lihat
- Validasi & state khusus: Bobot tervalidasi; sumber data kosong dibedakan dari nol.


## [PER] Performance Management

**P0** · TAL, REQ04 · Baseline FR-07 · Aktor: Supervisor; HR; Employee. · Dependensi: KPI, approval, payroll.


Subfitur:
- **PER-001** Review — Nilai manual dengan alasan dan bukti.
- **PER-002** Feedback — Catatan dan rencana perbaikan dengan akses terbatas.
- **PER-003** Approval/publish — Skor hanya terlihat employee setelah publikasi.
- **PER-004** Histori — Revisi hasil tercatat; insentif hanya bila aturan disetujui.


**BR-PER:** Penilaian terkait KPI snapshot dan review; feedback terpisah dari catatan privat reviewer.  
**WF-PER:** Draft → Submitted → Reviewed → Approved → Published.  
**EX-PER:** Sengketa nilai membuka review ulang dengan versi baru, bukan overwrite.  
**UAT-PER:** Employee hanya melihat hasil sendiri setelah publish.  


**Halaman:** UI-PER-01 · portal M/E · rute `/performance`

- Data & filter: Periode, skor, review, feedback, status
- Aksi utama: Review, beri feedback, approve, publish
- Validasi & state khusus: Employee melihat hasil yang published; perubahan setelah final mengikuti workflow.


## [PAY] Payroll Management

**P0** · TAL, REQ05 · Baseline FR-08 · Aktor: Payroll Staff/Manager; Finance; Employee. · Dependensi: Employee, attendance, tax, benefit, approval.


Subfitur:
- **PAY-001** Struktur gaji individu — Komponen tetap/variabel dan tanggal efektif.
- **PAY-002** Periode/cut-off — Snapshot input tervalidasi; cegah run final ganda.
- **PAY-003** Calculation — Prorata, lembur, insentif dan potongan mengikuti formula sah.
- **PAY-004** Adjustment — Perubahan setelah lock melalui koreksi terotorisasi.
- **PAY-005** Approval/publish — Pembuat tidak approve sendiri; slip hanya data sendiri.
- **PAY-006** Pembayaran — Ekspor bank terbatas; status pembayaran terpisah dari approval.


**BR-PAY:** Struktur komponen efektif per orang; periode input terkunci; kalkulasi dan approval terpisah dari pembayaran.  
**WF-PAY:** Open → Cut-off → Calculated → Reviewed → Approved → Payment Pending → Paid/Reconciled → Closed; publish slip sesuai SOP.  
**EX-PAY:** Input invalid memblokir karyawan terkait; perubahan setelah approval membatalkan approval run terdampak; retry pembayaran tidak menggandakan transfer.  
**UAT-PAY:** Dua pegawai satu jabatan dengan gaji berbeda menghasilkan slip berbeda; periode closed tidak berubah saat gaji baru aktif.  


**Halaman:** UI-PAY-01 · portal M/E · rute `/payroll`

- Data & filter: Periode, karyawan, komponen, gross, potongan, net, status batch
- Aksi utama: Atur gaji, kalkulasi, adjustment, review, approve, publish, download slip
- Validasi & state khusus: Pisahkan kalkulator dan approver; periode terkunci; slip sendiri hanya setelah publish.


## [TAX] Tax Management

**P0** · TAL, REQ05, REQ11 · Baseline FR-09 · Aktor: Tax Staff; Payroll. · Dependensi: Payroll, employee.


Subfitur:
- **TAX-001** Profil pajak — Status dan identitas pajak akses terbatas.
- **TAX-002** Parameter — Versi aturan bertanggal efektif dan dapat ditelusuri.
- **TAX-003** Kalkulasi/review — Hasil cocok dengan test case tim tax.
- **TAX-004** Dokumen/export — Hanya pengguna berwenang; periode lama tidak berubah.


**BR-TAX:** Profil pajak dan versi aturan per periode; hasil pajak hanya dapat diubah dengan alasan, otorisasi dan rekalkulasi.  
**WF-TAX:** Profile validated → Calculated → Reviewed → Approved → Exported.  
**EX-TAX:** Profil tidak lengkap ditandai; jangan menebak tarif atau status; koreksi memicu review payroll.  
**UAT-TAX:** Perubahan parameter periode berikut tidak mengubah hasil pajak historis.  


**Halaman:** UI-TAX-01 · portal M/E · rute `/tax`

- Data & filter: Profil pajak, periode, parameter versi, hasil, dokumen
- Aksi utama: Edit profil berizin, review, export, unduh dokumen sendiri
- Validasi & state khusus: Masking identitas; tidak tampilkan formula belum disahkan sebagai final.


## [BEN] BPJS & Employee Benefits

**P0** · TAL, ADD · Baseline FR-09 · Aktor: HR Benefit; Payroll. · Dependensi: Employee, payroll.


Subfitur:
- **BEN-001** Kepesertaan — Status dan data program per pegawai.
- **BEN-002** Komponen — Parameter iuran dan dasar perhitungan berversi.
- **BEN-003** Rekonsiliasi — Bandingkan payroll dengan daftar kepesertaan.
- **BEN-004** Histori — Perubahan berlaku efektif tanpa mengubah run terkunci.


**BR-BEN:** Pisahkan kontribusi pemberi kerja dan pekerja; parameter dan status kepesertaan efektif.  
**WF-BEN:** Registered → Active → Changed/Inactive; Calculate → Reconcile.  
**EX-BEN:** Nomor peserta tidak valid atau selisih rekonsiliasi masuk exception queue.  
**UAT-BEN:** Komponen pemberi kerja tidak otomatis mengurangi take-home pay.  


**Halaman:** UI-BEN-01 · portal M/E · rute `/benefits`

- Data & filter: Kepesertaan, jenis benefit, komponen, tanggal efektif
- Aksi utama: Kelola, rekonsiliasi, lihat histori sendiri
- Validasi & state khusus: Data sensitif terbatas; perubahan efektif tidak menimpa histori.


## [REI] Reimbursement Management

**P1** · TAL, ADD · Baseline FR-14 · Aktor: Employee; Finance. · Dependensi: Approval, finance.


Subfitur:
- **REI-001** Klaim — Kategori, nominal, tanggal dan bukti.
- **REI-002** Validasi — Cek batas policy dan potensi duplikasi.
- **REI-003** Approval — Keputusan dan alasan terekam.
- **REI-004** Pembayaran — Status dibedakan dari persetujuan; histori dapat dilihat sendiri.


**BR-REI:** Bukti dan kategori klaim wajib; limit dan duplikasi dicek; pembayaran terpisah dari approval.  
**WF-REI:** Draft → Submitted → Approved/Rejected → Payment Pending → Paid.  
**EX-REI:** Bukti duplikat atau nominal melebihi limit ditandai; retur untuk revisi.  
**UAT-REI:** Klaim yang sama tidak dibayar dua kali lewat payroll dan finance.  


**Halaman:** UI-REI-01 · portal M/E · rute `/reimbursements`

- Data & filter: Kategori, nominal, tanggal, bukti, status
- Aksi utama: Ajukan, review, approve, catat pembayaran
- Validasi & state khusus: Deteksi duplikat bukti; status pembayaran berbeda dari approval.


## [CAR] Career Portal

**P0** · TAL, REQ06 · Baseline FR-10 · Aktor: Applicant; Recruitment. · Dependensi: ATS, storage, auth.


Subfitur:
- **CAR-001** Lowongan publik — Filter posisi/lokasi; hanya lowongan aktif.
- **CAR-002** Registrasi/profil — Verifikasi akun dan persetujuan informasi privasi.
- **CAR-003** Lamaran — Upload CV dan formulir; nomor referensi unik.
- **CAR-004** Tracking — Status publik dan jadwal hanya milik pelamar; lowongan tutup menolak lamaran.


**BR-CAR:** Hanya lowongan published dan belum ditutup terlihat; pelamar mengakses lamaran sendiri.  
**WF-CAR:** Register → Verify → Profile → Apply → Track/Withdraw.  
**EX-CAR:** Lamaran terlambat atau duplikat per vacancy ditolak; dokumen sensitif bertahap.  
**UAT-CAR:** Pelamar A tidak dapat membuka CV B lewat URL langsung.  


**Halaman:** UI-CAR-01 · portal C · rute `/careers`

- Data & filter: Posisi, lokasi, layanan, deskripsi, persyaratan, status lamaran
- Aksi utama: Cari, filter, daftar, apply, tracking
- Validasi & state khusus: Lowongan tutup tidak menerima submit; consent dan dokumen sesuai tahap.


## [ATS] Recruitment & ATS

**P0** · TAL, REQ09 · Baseline FR-11 · Aktor: Recruitment Staff/Manager. · Dependensi: Career, manpower, onboarding.


Subfitur:
- **ATS-001** Vacancy — Buat dari manpower request dan publikasikan setelah approval.
- **ATS-002** Screening — Filter kandidat dan catat alasan keputusan.
- **ATS-003** Pipeline — Tahap dapat dikonfigurasi; perpindahan tercatat.
- **ATS-004** Interview/offering — Jadwal, hasil, penawaran dan keputusan.
- **ATS-005** Hiring — Konversi kandidat yang disetujui sekali saja ke data employee.


**BR-ATS:** Pipeline dapat dikonfigurasi; perpindahan tahap dicatat; hiring terkait kuota dan persetujuan.  
**WF-ATS:** New → Screening → Shortlisted → Interview/Assessment → Offering → Accepted → Hired/Rejected/Withdrawn.  
**EX-ATS:** Offer kedaluwarsa atau ditolak kembali ke keputusan recruiter; kandidat tidak otomatis aktif.  
**UAT-ATS:** Hiring retry menghasilkan satu employee draft saja.  


**Halaman:** UI-ATS-01 · portal M · rute `/recruitment`

- Data & filter: Vacancy, kandidat, tahap, jadwal, catatan, offering
- Aksi utama: Publish, screening, pindah tahap, jadwalkan, hiring
- Validasi & state khusus: Alternatif tabel untuk drag-drop; konfirmasi perubahan tahap; hindari duplikat hiring.


## [ASM] Candidate Assessment

**P0** · TAL, REQ09 · Baseline FR-11 · Aktor: Recruitment; Interviewer. · Dependensi: ATS, approval.


Subfitur:
- **ASM-001** Template penilaian — Kompetensi dan skala nilai.
- **ASM-002** Assessment — Catat hasil dan evaluator.
- **ASM-003** Perbandingan — Tampilkan indikator relevan dengan posisi.
- **ASM-004** Keputusan — Skor tidak otomatis menerima/menolak; alasan manusia tercatat.


**BR-ASM:** Rubrik dan bobot versi efektif; penilai hanya mengakses kandidat yang ditugaskan.  
**WF-ASM:** Assigned → In Progress → Submitted → Reviewed → Final.  
**EX-ASM:** Nilai belum lengkap tidak dianggap nol; perubahan final memerlukan review.  
**UAT-ASM:** Penilai tidak dapat mengubah skor final tanpa kewenangan.  


**Halaman:** UI-ASM-01 · portal M · rute `/assessments`

- Data & filter: Template, indikator, skor, evaluator, keputusan
- Aksi utama: Buat, nilai, bandingkan, submit keputusan
- Validasi & state khusus: Batasi catatan evaluator; skor dan keputusan dibedakan.


## [ONB] Employee Onboarding

**P0** · TAL, SMS · Baseline FR-11 · Aktor: HR; Recruitment; Employee. · Dependensi: ATS, contract, assignment.


Subfitur:
- **ONB-001** Konversi — Tarik data kandidat relevan tanpa duplikasi.
- **ONB-002** Checklist — Dokumen, kontrak, akun dan perlengkapan.
- **ONB-003** Aktivasi — Akun employee aktif sesuai persetujuan dan tanggal.
- **ONB-004** Handover — Status kesiapan penempatan terlihat oleh HR.


**BR-ONB:** Konversi kandidat menyimpan relasi asal; checklist wajib menurut jenis kerja.  
**WF-ONB:** Draft employee → Checklist → Verified → Ready → Active pada tanggal mulai.  
**EX-ONB:** Dokumen/kontrak wajib belum lengkap menahan aktivasi kecuali pengecualian resmi.  
**UAT-ONB:** Kandidat belum disahkan tidak bisa clock in sebagai employee aktif.  


**Halaman:** UI-ONB-01 · portal M/E · rute `/onboarding`

- Data & filter: Kandidat, checklist, PIC, tenggat, status aktivasi
- Aksi utama: Konversi, assign, checklist, aktivasi
- Validasi & state khusus: Tampilkan prasyarat belum lengkap; konversi tidak menggandakan identitas.


## [OFF] Employee Offboarding

**P1** · TAL, ADD · Baseline FR-14 · Aktor: HR; Operations; Finance. · Dependensi: Employee, payroll, assets.


Subfitur:
- **OFF-001** Pengajuan keluar — Alasan dan tanggal efektif.
- **OFF-002** Checklist — Pengembalian aset, penutupan assignment dan hak akses.
- **OFF-003** Final settlement — Data diteruskan ke payroll untuk review.
- **OFF-004** Arsip — Akun nonaktif tidak login; histori dipertahankan sesuai retensi.


**BR-OFF:** Tanggal efektif keluar mengakhiri assignment dan akses; settlement serta aset dilacak terpisah.  
**WF-OFF:** Requested → Approved → Clearance → Settlement → Offboarded → Archived.  
**EX-OFF:** Tiket atau aset terbuka ditindaklanjuti; akses kerja dicabut sesuai tanggal tanpa menghapus arsip.  
**UAT-OFF:** Akun keluar tidak bisa login operasional; akses slip historis mengikuti SOP.  


**Halaman:** UI-OFF-01 · portal M/E · rute `/offboarding`

- Data & filter: Tanggal akhir, alasan, checklist, aset, settlement
- Aksi utama: Ajukan, review, checklist, arsip
- Validasi & state khusus: Akses dicabut sesuai tanggal efektif; histori tidak hilang.


## [CTR] Automatic Contract Generator

**P0** · REQ07 · Baseline FR-12 · Aktor: HR General; HR Manager; Employee. · Dependensi: Employee, placement, salary, document.


Subfitur:
- **CTR-001** Template — Placeholder dan versi disetujui.
- **CTR-002** Generate — Isi biodata, jabatan, gaji, lokasi dan tanggal; field kosong memblokir finalisasi.
- **CTR-003** Preview/approval — Nomor unik dan dokumen final tidak dapat ditimpa.
- **CTR-004** Distribusi — PDF/DOCX dan akses milik employee.
- **CTR-005** Lifecycle — Draft/approved/sent/signed/expired terpisah; reminder masa akhir.


**BR-CTR:** Template disahkan HR/legal; nomor unik; snapshot data merge dan versi template tersimpan.  
**WF-CTR:** Draft template → Approved; Generated → Reviewed → Approved → Sent → Signed → Active → Expired/Terminated.  
**EX-CTR:** Variabel kosong memblokir penerbitan; dokumen unsigned bukan kontrak aktif; revisi membuat versi baru.  
**UAT-CTR:** Generate massal mengisi data tiap orang; kontrak lama tidak berubah saat gaji berubah.  


**Halaman:** UI-CTR-01 · portal M/E · rute `/contracts`

- Data & filter: Template, versi, variabel, karyawan, masa berlaku, status tanda tangan
- Aksi utama: Generate, preview, approve, distribusi, unduh
- Validasi & state khusus: Variabel kosong memblokir generate final; draft berbeda dari signed.


## [DOC] Document Management

**P0** · TAL, SYS · Baseline FR-01,12 · Aktor: HR; Employee. · Dependensi: Storage, contract, audit.


Subfitur:
- **DOC-001** Repository — Dokumen per jenis dan pemilik.
- **DOC-002** Upload — Validasi file dan penyimpanan privat.
- **DOC-003** Versioning — Versi final kontrak tidak tertimpa.
- **DOC-004** Access/retention — Unduh hanya berizin; penghapusan sesuai kebijakan.


**BR-DOC:** File privat, metadata pemilik/kategori/versi, validasi tipe dan pemindaian.  
**WF-DOC:** Upload → Quarantine → Available/Rejected → Superseded/Archived.  
**EX-DOC:** File berbahaya ditolak; link expired harus meminta otorisasi ulang.  
**UAT-DOC:** User tanpa hak gagal mengunduh meskipun mengetahui ID file.  


**Halaman:** UI-DOC-01 · portal M/E · rute `/documents`

- Data & filter: Kategori, nama file, versi, pemilik, retensi
- Aksi utama: Upload, preview, download, versi baru
- Validasi & state khusus: URL privat dan kedaluwarsa; tolak file berbahaya.


## [HLP] Employee Helpdesk

**P0** · REQ08 · Baseline FR-13 · Aktor: Employee; CS; HR; Payroll; Tax; IT. · Dependensi: Notification, scope, storage.


Subfitur:
- **HLP-001** Create ticket — Kategori, judul, pesan, lampiran dan nomor unik.
- **HLP-002** Routing — Kategori gaji ke payroll, pajak ke tax dan lainnya sesuai konfigurasi.
- **HLP-003** Conversation — Balasan dan attachment hanya pihak berwenang.
- **HLP-004** SLA/escalation — Waktu layanan dihitung sesuai kalender; overdue ditandai.
- **HLP-005** Resolve/reopen — Status, alasan dan histori dapat dipantau employee.


**BR-HLP:** Routing berdasarkan kategori dan scope; tiket sensitif hanya tim khusus; SLA terkonfigurasi.  
**WF-HLP:** Open → Assigned → In Progress → Waiting Employee → Resolved → Closed; Reopened bila perlu.  
**EX-HLP:** Tidak ada petugas: masuk antrean fallback; SLA lewat memicu eskalasi, bukan penutupan.  
**UAT-HLP:** Tiket gaji diarahkan Payroll; admin umum tidak melihat keluhan rahasia.  


**Halaman:** UI-HLP-01 · portal M/E · rute `/helpdesk`

- Data & filter: Kategori, subjek, prioritas, status, percakapan, SLA
- Aksi utama: Buat, assign, balas, eskalasi, resolve, reopen
- Validasi & state khusus: Tiket rahasia tidak muncul pada antrean umum; lampiran privat.


## [TRN] Training & Certification

**P1** · SMS, ADD · Baseline FR-14 · Aktor: HR; Supervisor. · Dependensi: Employee, assignment.


Subfitur:
- **TRN-001** Master training — Topik, penyelenggara dan periode.
- **TRN-002** Assignment — Peserta sesuai pekerjaan.
- **TRN-003** Completion — Nilai, bukti dan status.
- **TRN-004** Certification — Masa berlaku dan reminder; laporan kesiapan kerja.


**BR-TRN:** Pelatihan dan sertifikat terkait posisi; masa berlaku sesuai dokumen.  
**WF-TRN:** Assigned → In Progress → Completed/Failed → Certified → Expired.  
**EX-TRN:** Sertifikat kedaluwarsa memberi alert; blokir penempatan hanya bila kebijakan mewajibkan.  
**UAT-TRN:** Perpanjangan sertifikat menyimpan histori lama.  


**Halaman:** UI-TRN-01 · portal M/E · rute `/training`

- Data & filter: Pelatihan, peserta, jadwal, completion, sertifikat
- Aksi utama: Buat, assign, catat hasil, unduh sertifikat
- Validasi & state khusus: Tampilkan masa berlaku dan status completion terpisah.


## [AST] Asset Management

**P1** · ADD · Baseline FR-14 · Aktor: GA; Employee. · Dependensi: Employee, site, offboarding.


Subfitur:
- **AST-001** Inventaris — Kode unik, kondisi dan tipe.
- **AST-002** Distribusi — Seragam/alat tercatat ke pegawai atau site.
- **AST-003** Pengembalian — Kondisi dan tanggal tercatat.
- **AST-004** Rekap — Stok dan aset outstanding dapat ditelusuri.


**BR-AST:** Nomor aset unik; satu pemegang aktif per unit; barang habis pakai dicatat terpisah.  
**WF-AST:** Available → Assigned → Returned/Repair/Lost → Retired.  
**EX-AST:** Aset rusak atau hilang membutuhkan berita acara; potongan gaji tidak otomatis.  
**UAT-AST:** Aset aktif tidak dapat diserahkan ke dua pegawai bersamaan.  


**Halaman:** UI-AST-01 · portal M/E · rute `/assets`

- Data & filter: Kode aset, kondisi, pemegang, site, status
- Aksi utama: Tambah, serahkan, kembali, rekap
- Validasi & state khusus: Cegah distribusi ganda; bukti serah terima dan kondisi.


## [ESS] Employee Self-Service

**P0** · TAL, REQ10 · Baseline FR-14 · Aktor: Employee. · Dependensi: Seluruh modul employee.


Subfitur:
- **ESS-001** Home — Jadwal, absensi dan pengumuman pribadi.
- **ESS-002** Aktivitas — Laporan kerja, pengajuan dan status sendiri.
- **ESS-003** Dokumen — Slip, kontrak dan KPI yang sudah dipublish.
- **ESS-004** Profil/inbox — Ajukan koreksi data dan baca notifikasi.
- **ESS-005** Helpdesk — Buat dan pantau tiket sendiri.


**BR-ESS:** Hanya data sendiri; status transaksi mengikuti modul sumber; tidak menyimpan salinan berbeda.  
**WF-ESS:** Login → Home → Aksi modul → Riwayat/Inbox.  
**EX-ESS:** Akun nonaktif atau sesi kedaluwarsa ditolak; fitur sesuai role dan assignment.  
**UAT-ESS:** Employee tidak dapat mengakses slip gaji orang lain.  


**Halaman:** UI-ESS-01 · portal E · rute `/me`

- Data & filter: Shift, aktivitas, dokumen, profil, inbox
- Aksi utama: Quick access, lihat data sendiri, ajukan perubahan
- Validasi & state khusus: Tidak ada akses direktori admin; data sensitif tidak tampil di kartu home.


## [CPT] Client Portal

**P2** · SMS, ADD · Baseline FR-02,14 · Aktor: Client PIC. · Dependensi: Client, project, work report.


Subfitur:
- **CPT-001** Login klien — Scope proyek sendiri.
- **CPT-002** Manpower — Daftar penempatan yang diizinkan.
- **CPT-003** Monitoring — Ringkasan kehadiran dan laporan kerja yang disetujui.
- **CPT-004** Feedback — Catat evaluasi layanan; tidak membuka payroll atau NIK default.


**BR-CPT:** P2; akses klien dibatasi kontrak/proyek dan field yang disepakati.  
**WF-CPT:** Invited → Active → View/Feedback → Revoked.  
**EX-CPT:** Tidak ada akses payroll, pajak, dokumen pribadi kecuali dasar dan izin khusus.  
**UAT-CPT:** PIC A tidak melihat proyek B melalui filter atau ekspor.  


**Halaman:** UI-CPT-01 · portal CL · rute `/client`

- Data & filter: Proyek, site, fulfillment, laporan yang diizinkan
- Aksi utama: Filter, lihat, feedback
- Validasi & state khusus: P2; tidak ada akses payroll, CV, rekening atau proyek klien lain.


## [BIL] Billing & Invoice

**P2** · SMS, ADD · Baseline FR-02,08 · Aktor: Finance; Operations. · Dependensi: Project, manpower, attendance.


Subfitur:
- **BIL-001** Rate card — Tarif kontrak jasa bertanggal efektif.
- **BIL-002** Billing draft — Kuantitas jasa dari data tervalidasi.
- **BIL-003** Review — Koreksi dan approval terpisah dari payroll.
- **BIL-004** Invoice — Nomor unik, status dan export; tidak dianggap ERP penuh.


**BR-BIL:** P2; rate card efektif per kontrak; sumber billable tervalidasi, berbeda dari gaji pegawai.  
**WF-BIL:** Draft → Calculated → Reviewed → Approved → Issued → Paid/Void.  
**EX-BIL:** Selisih atau sengketa memerlukan adjustment/credit sesuai SOP; invoice final tidak ditimpa.  
**UAT-BIL:** Perubahan tarif baru tidak mengubah invoice yang sudah issued.  


**Halaman:** UI-BIL-01 · portal M · rute `/billing`

- Data & filter: Klien, proyek, periode, rate, draft, invoice
- Aksi utama: Buat rate, generate, review, terbitkan
- Validasi & state khusus: P2; bedakan tagihan jasa dari gaji; snapshot periode.


## [APR] Approval Management

**P0** · TAL, SYS · Baseline FR-03 · Aktor: Approver; Super Admin. · Dependensi: Role, notification, audit.


Subfitur:
- **APR-001** Workflow — Definisi tahap dan role per tipe transaksi.
- **APR-002** Inbox — Tampilkan hanya tugas aktif dalam scope.
- **APR-003** Decision — Approve/reject/revise dengan alasan dan waktu.
- **APR-004** Delegasi — Periode dan batas kewenangan; cegah self-approval kritis.


**BR-APR:** Workflow versi efektif, langkah berurutan/paralel sesuai konfigurasi; delegasi memiliki batas.  
**WF-APR:** Draft → Submitted → Pending Step → Approved/Rejected/Returned.  
**EX-APR:** Approver tidak aktif diarahkan ke fallback resmi; tidak auto-approve diam-diam.  
**UAT-APR:** Approval paralel bersamaan menghasilkan satu status final konsisten.  


**Halaman:** UI-APR-01 · portal M/E · rute `/approvals`

- Data & filter: Jenis, pemohon, status, tahap, approver, histori
- Aksi utama: Approve, reject, return, delegasi
- Validasi & state khusus: Tolak self-approval untuk transaksi kritis; alasan wajib ketika reject/return.


## [NTF] Notification Management

**P0** · SYS, ADD · Baseline FR-03,14 · Aktor: Semua pengguna. · Dependensi: Approval, contract, shift.


Subfitur:
- **NTF-001** In-app inbox — Notifikasi event dan status baca.
- **NTF-002** Template — Pesan per event tanpa data sensitif berlebih.
- **NTF-003** Reminder — Kontrak, shift, approval, tiket sesuai konfigurasi.
- **NTF-004** Delivery log — Kegagalan dapat diulang tanpa duplikasi pesan.


**BR-NTF:** Notifikasi mengikuti event, recipient scope dan preferensi; isi sensitif minimal.  
**WF-NTF:** Queued → Sent/Failed → Retry → Delivered/Dead Letter.  
**EX-NTF:** Kegagalan kanal eksternal tidak menghapus inbox; retry deduplikasi.  
**UAT-NTF:** Event sama tidak mengirim pengingat ganda tanpa aturan pengulangan.  


**Halaman:** UI-NTF-01 · portal M/E/C/CL · rute `/inbox`

- Data & filter: Jenis, waktu, status baca, referensi, kanal
- Aksi utama: Baca, tandai, buka referensi, atur template admin
- Validasi & state khusus: Notifikasi tidak memuat gaji atau dokumen sensitif di preview.


## [RPT] Reports & Analytics

**P0** · TAL, SMS · Baseline FR-02,14 · Aktor: Management; Admin scoped. · Dependensi: Employee, attendance, payroll.


Subfitur:
- **RPT-001** Workforce report — Headcount, fulfillment dan penempatan.
- **RPT-002** Attendance report — Status per periode dan site.
- **RPT-003** Payroll report — Agregat dan detail hanya role berwenang.
- **RPT-004** Export — Filter dipertahankan, scope ditegakkan dan aktivitas tercatat.


**BR-RPT:** Filter periode, scope, definisi metrik dan snapshot dicantumkan; ekspor ikut field permission.  
**WF-RPT:** Request → Generate → Ready → Download/Expired.  
**EX-RPT:** Dataset besar diproses asinkron; akses dicabut sebelum download menyebabkan penolakan.  
**UAT-RPT:** Angka ringkasan sama dengan detail berfilter identik.  


**Halaman:** UI-RPT-01 · portal M · rute `/reports`

- Data & filter: Jenis laporan, periode, scope, filter, status export
- Aksi utama: Preview, filter, export
- Validasi & state khusus: Scope export sama dengan tampilan; file sementara privat.


## [RBAC] Role & Permission Management

**P0** · SYS, REQ10, REQ11 · Baseline FR-03,14 · Aktor: Super Admin. · Dependensi: Auth, audit.


Subfitur:
- **RBAC-001** Role editor — Assign permission per aksi dan modul.
- **RBAC-002** Data scope — Wilayah, proyek, site, bawahan, own.
- **RBAC-003** Field access — Gaji, rekening, NIK dan tiket rahasia terbatas.
- **RBAC-004** Revocation — Perubahan akses berlaku pada request berikutnya dan diaudit.


**BR-RBAC:** Deny default, role dan scope kombinasi terkontrol; field gaji/pajak terpisah; perubahan hak diaudit.  
**WF-RBAC:** Draft role → Reviewed → Assigned → Revoked.  
**EX-RBAC:** Hak admin kritis memerlukan persetujuan sesuai SOP; cabut sesi/cache hak.  
**UAT-RBAC:** Tax tidak bisa publish payroll tanpa permission eksplisit; akses dicabut langsung efektif.  


**Halaman:** UI-RBAC-01 · portal M · rute `/settings/access`

- Data & filter: Role, permission, scope, field, pengguna, effective date
- Aksi utama: Buat role, assign, preview, revoke
- Validasi & state khusus: Cegah privilege escalation; perubahan kritis dicatat dan sesi terdampak dicabut.


## [CFG] System Configuration

**P0** · SYS · Baseline FR-03 · Aktor: Super Admin; Admin berwenang. · Dependensi: Role, audit.


Subfitur:
- **CFG-001** Master settings — Timezone, kalender, tipe status dan penomoran.
- **CFG-002** Policy settings — Aturan absensi, shift dan approval berversi.
- **CFG-003** Import configuration — Validasi dan preview sebelum penerapan.
- **CFG-004** Change history — Siapa, kapan dan nilai sebelum/sesudah.


**BR-CFG:** Parameter versi efektif; validasi tipe/rentang; perubahan kritis perlu approval.  
**WF-CFG:** Draft → Validated → Approved → Effective → Retired.  
**EX-CFG:** Konfigurasi konflik ditolak; rollback melalui versi baru.  
**UAT-CFG:** Policy baru berlaku pada tanggal yang ditetapkan, tidak mengubah histori.  


**Halaman:** UI-CFG-01 · portal M · rute `/settings`

- Data & filter: Master, policy, versi, effective date, change history
- Aksi utama: Edit draft, validasi, publish, import
- Validasi & state khusus: Tampilkan dampak kebijakan dan versi; histori tidak berubah.


## [AUD] Audit Log & Security

**P0** · SYS · Baseline FR-03 · Aktor: Super Admin; Auditor; IT. · Dependensi: Seluruh modul.


Subfitur:
- **AUD-001** Audit events — Aksi kritis, aktor, waktu dan objek.
- **AUD-002** Security log — Percobaan login dan penolakan akses tanpa rahasia.
- **AUD-003** File security — Validasi MIME, ukuran, malware dan URL terbatas.
- **AUD-004** Backup/restore — Backup terenkripsi dan bukti uji pemulihan.


**BR-AUD:** Log append-only dan redaksi rahasia; akses audit terbatas; backup dan restore teruji.  
**WF-AUD:** Event recorded → Retained → Archived/Disposed sesuai kebijakan; backup → Verify → Restore test.  
**EX-AUD:** Kegagalan audit transaksi kritis memblokir commit atau masuk mekanisme durable yang disahkan.  
**UAT-AUD:** Perubahan gaji tercatat aktor dan versi; restore test membuktikan data dapat dipulihkan.  


**Halaman:** UI-AUD-01 · portal M · rute `/audit`

- Data & filter: Event, aktor, aksi, waktu, objek, scope, hasil
- Aksi utama: Cari, filter, review, export berizin, restore terkendali
- Validasi & state khusus: Log tidak dapat diedit melalui UI; secret dan data sensitif disamarkan.


# L. Role & permission


Usulan least privilege: semua aksi ditolak secara default. Role memberi kemampuan; scope membatasi objek; field permission membatasi atribut; status workflow membatasi transaksi. Grant tidak boleh melampaui kewenangan pemberi. Super Admin mengelola konfigurasi, bukan otomatis pembaca gaji atau keluhan rahasia. Akses darurat jika disetujui harus terbatas waktu, alasan, MFA dan audit.

  ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Role**                 **Aksi yang diizinkan (kode modul)**                                                           **Scope / batas**
  ------------------------ ---------------------------------------------------------------------------------------------- ----------------------------------------------------------------------
  Super Admin              RBAC: create/update/assign/revoke; CFG: configure/publish; AUD: review                         Perusahaan; akses bisnis sensitif memerlukan grant terpisah.

  Management               DASH/RPT: view, drill-down, export agregat                                                     Perusahaan atau unit mandat; tanpa edit transaksi.

  HR General               EMP/ORG/CTR/DOC/ONB/OFF/LEV: create/update/submit; BEN: maintain                               Unit yang ditugaskan; rekening/gaji hanya dengan grant field.

  HR Manager               EMP/CTR/LEV/ONB/OFF: review/approve; RPT: view                                                 Unit mandat; tidak menyetujui transaksi sendiri.

  Recruitment Staff        MAN: view; ATS/CAR/ASM: create/update/screen/schedule/submit                                   Vacancy yang ditugaskan; tidak mengakses payroll.

  Recruitment Manager      ATS/ASM: review/approve hiring; MAN: review jika mandat                                        Vacancy/unit mandat; pemisahan maker-checker.

  Payroll Staff            PAY: view/calculate/adjust/submit; ATT/OVT: view hasil sah                                     Batch payroll yang ditugaskan; tidak approve atau bayar.

  Payroll Manager          PAY: review/approve/publish sesuai status                                                      Batch mandat; tidak approve kalkulasi sendiri.

  Tax Staff                TAX: view/calculate/review/export; PAY: view komponen pajak                                    Karyawan dalam mandat; tidak melihat rekening tanpa grant.

  Finance                  PAY/REI: payment/reconcile; BIL: manage jika P2                                                Batch approved; tidak mengubah gaji atau pajak.

  Compensation & Benefit   BEN: manage/reconcile; PAY: view komponen benefit                                              Unit mandat; field terbatas.

  Operations Manager       CLI/PRO/SITE/ASN/MAN/SHF/ATT/WRK: manage/review; KPI/PER: review                               Proyek/wilayah mandat; tanpa gaji pribadi.

  Area Coordinator         ASN/SHF/ATT/WRK: manage/review; MAN: submit                                                    Wilayah ditugaskan, termasuk site sah.

  Site Supervisor          ATT/WRK/LEV/OVT/PER: review; SHF: edit jika grant                                              Site/tim dan periode penempatan yang ditugaskan.

  Attendance Admin         ATT/SHF: configure/correct/import/publish sesuai grant                                         Site/unit mandat; koreksi harus tercatat.

  Performance Admin        KPI/PER/FRM: configure/assign/calculate/submit                                                 Unit mandat; publish hanya dengan grant terpisah.

  Helpdesk Staff           HLP: view/assign/reply/resolve                                                                 Kategori dan tiket ditugaskan; rahasia memerlukan grant khusus.

  IT Support               HLP: technical queue; AUD: security log bila grant                                             Tanpa akses konten payroll/HR default.

  General Affairs          AST: manage; HLP: queue perlengkapan                                                           Aset/site mandat.

  Auditor                  AUD/RPT: view/export bila mandat                                                               Read-only, rentang waktu dan objek audit terbatas.

  Employee                 ESS/ATT/WRK/LEV/OVT/REI/HLP: own submit/view; SHF/KPI/PER/PAY/TAX/CTR/DOC: own view/download   Sendiri; hasil hanya jika published; tidak edit gaji atau KPI final.

  Applicant                CAR: view public, own profile/apply/track                                                      Lamaran sendiri; tidak mengakses ATS internal.

  Client PIC (P2)          CPT: view/feedback                                                                             Proyek klien sendiri; tanpa data gaji, pajak, CV atau keluhan.
  ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

### L.1 / Evaluasi akses per request

1\. Validasi sesi, identitas dan MFA jika diperlukan. 2. Periksa permission modul.aksi (contoh PAY.calculate dan PAY.approve terpisah). 3. Interseksikan scope yang melekat pada grant tersebut dengan objek dan tanggal efektif; jangan menggabungkan aksi role A dengan scope role B. 4. Periksa field dan status workflow, konflik self-approval, serta feature flag. 5. Audit keputusan untuk aksi kritis; tolak tanpa mutasi bila salah satu syarat gagal.

  -----------------------------------------------------------------------------------------------------------------------------------------------
  **Data sensitif**                   **Default akses**
  ----------------------------------- -----------------------------------------------------------------------------------------------------------
  Gaji dan rekening                   Payroll/Finance sesuai tugas; employee sendiri setelah publish; HR atau admin lain hanya grant eksplisit.

  NIK, CV, dokumen                    HR/recruitment sesuai tahap dan mandat; masking di daftar; unduh diaudit.

  Foto/GPS absensi                    Attendance/Operations sesuai site dan kebutuhan; tidak tampil ke client secara default.

  Keluhan rahasia                     Pemohon dan petugas khusus; atasan tidak otomatis mendapat akses.

  Export dan audit                    Permission terpisah dari view; filter server, masking dan tautan berumur terbatas.
  -----------------------------------------------------------------------------------------------------------------------------------------------


# M. User journey & interaksi


### UJ-01 / Absensi

Employee membuka Home → melihat shift/site → memberi izin kamera/GPS jika diwajibkan → preview → submit → bukti sukses dan histori.

Exception: Izin ditolak, lokasi di luar radius, jaringan putus: tampilkan alasan dan opsi retry/koreksi sesuai policy; jangan tampilkan sukses sebelum server mengonfirmasi.

### UJ-02 / Jadwal individu

Attendance Admin memilih divisi/site → grid jadwal → override individu → cek konflik → preview perubahan → publish → employee menerima jadwal.

Exception: Konflik harus diselesaikan sebelum publish; perubahan bersamaan memicu reload dan review ulang.

### UJ-03 / Laporan dan KPI

Employee memilih tugas → isi form versi aktif → unggah foto → submit → supervisor review → revisi atau approve → KPI menggunakan data yang sah.

Exception: Draft dipertahankan ketika gagal; foto gagal ditandai; hasil KPI belum final tidak ditampilkan sebagai final.

### UJ-04 / Payroll

Payroll Staff memilih periode → validasi input → kalkulasi → review anomali → Tax review → Manager approve → Finance reconcile → publish slip sesuai workflow.

Exception: Jangan mengubah batch terkunci; adjustment melalui proses resmi; pembayaran parsial/gagal ditampilkan terpisah.

### UJ-05 / Rekrutmen

Pelamar mencari lowongan → detail → registrasi → upload CV → submit → tracking → interview/offering → hiring approval.

Exception: Lowongan ditutup saat submit: beri pesan dan pertahankan profil; tidak menjanjikan kelulusan.

### UJ-06 / Kontrak

HR pilih template dan karyawan → isi variabel otomatis → preview → approval → tanda tangan melalui mekanisme yang disetujui → distribusi.

Exception: Variabel kosong atau template tidak sah memblokir final; status signed hanya berdasarkan bukti.

### UJ-07 / Helpdesk

Employee pilih kategori → tulis tiket dan lampiran → nomor tiket → percakapan → resolve/reopen.

Exception: Keluhan rahasia melalui jalur khusus; SLA dan eskalasi mengikuti konfigurasi.

### UJ-08 / Hak akses

Super Admin memilih role → aksi → scope → field → preview effective permission → approval jika diperlukan → assign/revoke.

Exception: Tolak grant berlebih, self-escalation dan akses lintas scope; cabut sesi sesuai policy.

### M.1 / UI system dan responsive requirements

  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  **Area**                            **Requirement usulan**
  ----------------------------------- -------------------------------------------------------------------------------------------------------------------------------------------------------------------------
  Visual                              Nuansa navy/biru SMS; warna status selalu disertai teks/icon. Font sans-serif, hierarki judul konsisten, angka rupiah dan tanggal format Indonesia.

  Desktop                             Sidebar collapsible, breadcrumb, tabel server-side, toolbar filter, panel detail. Pada lebar 1024 px ke atas tidak ada horizontal scroll halaman kecuali grid kompleks.

  Mobile                              Uji 360 dan 390 px; satu kolom, area sentuh minimal 44×44 px sebagai target desain, navigasi bawah employee; tabel menjadi kartu atau scroll lokal berlabel.

  Form                                Label eksplisit, required marker, bantuan format, validasi inline dan ringkasan error; fokus ke field pertama yang salah; peringatan sebelum meninggalkan draft.

  Table                               Search, filter, sort, pagination, jumlah hasil, reset filter, column visibility bila diperlukan; pilihan bulk jelas antara halaman aktif dan semua hasil.

  Accessibility                       Target WCAG 2.2 AA sebagai usulan; keyboard, fokus terlihat, label pembaca layar, kontras, zoom 200%, alternatif keyboard untuk drag-drop.

  Upload                              Tipe/ukuran sesuai konfigurasi, preview, progress, cancel/retry, status scan; tidak ada tautan publik atau metadata sensitif yang tidak diperlukan.

  Time & locale                       Tampilkan zona waktu site untuk shift lintas wilayah; tanggal kerja dan tanggal kalender dibedakan; penyimpanan waktu mengikuti V1.2.

  Destructive action                  Dialog dengan nama objek, dampak dan alasan; jangan gunakan hard delete untuk histori transaksi; confirmation untuk publish dan pembayaran.

  Performance                         Skeleton untuk fetch, progress untuk job massal, status job dan hasil per baris; target SLA/performa mengikuti NFR dan validasi klien.
  -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------

### M.2 / State standar

  --------------------------------------------------------------------------------------------------------------------------------------
  **State**                           **Perilaku UI**
  ----------------------------------- --------------------------------------------------------------------------------------------------
  Loading                             Skeleton atau spinner dengan label; cegah submit berulang.

  Empty                               Bedakan belum ada data, filter tanpa hasil dan tidak memiliki penempatan; CTA sesuai izin.

  Validation error                    Pesan spesifik per field; pertahankan input non-sensitif; tidak mengirim data invalid.

  Network/server error                Pesan aman, retry, reference ID; cek status server sebelum mengulang mutasi.

  Success                             Konfirmasi hasil aktual, ID transaksi dan link histori; bukan hanya toast.

  Forbidden / expired                 403/404 aman atau login ulang; jangan tampilkan data dari cache pengguna sebelumnya.

  Conflict / locked                   Tampilkan perubahan terbaru atau alasan terkunci; arahkan ke adjustment/review, bukan overwrite.
  --------------------------------------------------------------------------------------------------------------------------------------


# N. UAT UX, security dan keputusan terbuka


----------------------------------------------------------------------------------------------------------------------------------------------------
  **ID**                  **Skenario**                                        **Kriteria lulus**
  ----------------------- --------------------------------------------------- ------------------------------------------------------------------------
  UX-01                   Employee mobile clock in, izin GPS ditolak          Pesan jelas; tidak ada absensi palsu; retry sesuai kebijakan.

  UX-02                   Shift individu diubah dengan jadwal bertabrakan     Konflik terlihat dan publish diblokir.

  UX-03                   Upload 3 foto, satu gagal                           Dua sukses tetap tercatat pada draft; retry satu foto tanpa duplikasi.

  UX-04                   Payroll Staff membuka endpoint approve              Ditolak backend; status batch tidak berubah.

  UX-05                   Employee A membuka slip B lewat URL                 Tidak ada data B pada body, file, cache atau preview.

  UX-06                   Tax mencoba membuka rekening tanpa grant            Field tidak tersedia di UI maupun API/export.

  UX-07                   Client A mengganti ID proyek menjadi B              Ditolak; tidak ada bocoran angka agregat atau lampiran.

  UX-08                   Applicant memeriksa status orang lain               Ditolak; lamaran sendiri tetap tersedia.

  UX-09                   Role dicabut saat pengguna membuka halaman          Request berikut ditolak; cache sensitif dibersihkan.

  UX-10                   Supervisor melihat antrean tiket rahasia            Tidak tampil tanpa grant khusus, termasuk pencarian dan export.

  UX-11                   Navigasi keyboard, zoom 200%, mobile 360px          Aksi utama dapat dijangkau; fokus jelas; label terbaca.

  UX-12                   Notifikasi menuju transaksi sudah dihapus/ditutup   Pesan aman dan kembali ke inbox; status tidak berubah.

  UX-13                   Import massal gagal sebagian                        Hasil per baris tersedia; retry hanya baris gagal.

  UX-14                   Dua admin mengubah record yang sama                 Konflik versi ditampilkan; tidak ada silent overwrite.
  ----------------------------------------------------------------------------------------------------------------------------------------------------

## N.1 / Release gate V1.3

Seluruh 11 kebutuhan klien memiliki jalur UI dan permission; 40 workspace terpetakan ke 169 subfitur baseline; skenario akses negatif diuji pada UI, API, download dan export. UAT dilakukan per persona dengan data uji sintetis. Tidak ada defect kritis akses, payroll atau kehilangan data yang terbuka. Wireframe high-fidelity dan hasil UAT aktual belum tersedia.

## N.2 / Decision register tambahan

  ----------------------------------------------------------------------------------------------
  **Keputusan**                                      **Pemilik usulan / status**
  -------------------------------------------------- -------------------------------------------
  Bahasa UI, brand guide, istilah jabatan            Management / HR --- TBD

  Role aktual, scope wilayah/site, matriks field     HR / IT Security --- TBD

  Approval dan pemisahan tugas payroll/contract      HR / Finance --- TBD

  Kamera/GPS, retensi foto dan fallback offline      Operations / IT / Legal --- TBD

  Kategori rahasia, SLA, eskalasi helpdesk           HR / Employee Relations --- TBD

  Client Portal dan data yang boleh dibagikan        Management / Legal --- TBD

  Target perangkat, browser, aksesibilitas dan SLA   Product / IT --- TBD

  Validasi wireframe dan acceptance criteria         Product owner / pengguna per role --- TBD
  ----------------------------------------------------------------------------------------------

Status: Draft V1.3, belum disetujui. Seluruh keputusan terbuka A--I tetap berlaku. V2.0 mengonsolidasikan hasil validasi, konflik dan perubahan scope sebelum baseline development.
