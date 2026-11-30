# HLP: helpdesk

## Alur
Karyawan membuat tiket (`/employee/helpdesk`) → antrean menurut kategori → petugas menugaskan, membalas, menyelesaikan (`/helpdesk`) → pemohon menutup atau membuka kembali. Status: Terbuka, Ditugaskan, Dikerjakan, Menunggu karyawan, Selesai, Ditutup, Dibuka kembali.

## Antrean dan akses
| Antrean | Izin | Role bawaan |
|---|---|---|
| Umum | `HLP.view` (+ `assign`/`reply`/`resolve` untuk bertindak) | Helpdesk Staff |
| Payroll | `HLP.queue_payroll` | Payroll Staff |
| Pajak | `HLP.queue_tax` | Tax Staff |
| Teknis | `HLP.technical_queue` | IT Support |
| Peralatan | `HLP.queue_equipment` | General Affairs |
| Rahasia | `HLP.confidential` | **tidak ada**; harus diberikan khusus |

- Scope penugasan berlaku (perusahaan, unit, proyek, site, wilayah, atau `resource:category`). Penugasan Payroll Staff ber-scope `batch` tidak mencakup tiket: beri scope perusahaan atau kategori.
- Daftar, pencarian, dan ekspor memakai saringan yang sama; tiket rahasia tidak pernah jatuh ke antrean umum. Ekspor tidak memuat subjek dan isi.
- Antrean tanpa petugas jatuh ke antrean umum (ditandai); tiket rahasia tetap rahasia.
- Isi pesan dan alasan disimpan terenkripsi. Lampiran di disk privat `helpdesk`. Notifikasi hanya memuat nomor tiket.
- Menyelesaikan tiket tidak mengubah data payroll atau kontrak.

## SLA (TODO-DEC-07)
Jam SLA per kategori kosong secara bawaan (tidak ada tenggat). Kalender: `hlp.sla_work_days`, `hlp.sla_day_start`, `hlp.sla_day_end` (bawaan 24×7; hari libur belum diperhitungkan). Tidak ada jeda saat menunggu karyawan. `hlp:escalate` (tiap jam) menandai tiket lewat tenggat dan memberi tahu petugas; tiket tidak ditutup otomatis. `hlp.reopen_days` kosong = tanpa batas.

## Belum dikerjakan
Kriteria tutup otomatis, template jawaban, laporan SLA, uji bersamaan MySQL, cek tampilan 360/390 px.
