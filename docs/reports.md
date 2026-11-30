# RPT: laporan

- `/reports`: tenaga kerja (kuota vs terisi), kehadiran (per karyawan dan site, maksimal 31 hari), payroll (agregat dan rincian per periode).
- Ringkasan dijumlahkan dari baris rincian yang sama; pratinjau (50 baris pertama) dan ekspor memakai penyusun yang sama.
- Lihat `RPT.view`, ekspor `RPT.export`. Payroll juga memerlukan `PAY.view` dan field `employee.salary` pada periodenya. Scope tiap izin diterapkan sendiri.
- Ekspor CSV disusun di antrean (`queue:work`), disimpan privat di disk `report`, kedaluwarsa sesudah `rpt.export_ttl_hours` (24, TODO-DEC-08); `rpt:prune` membersihkan berkas. Unduhan hanya oleh pemohon dan ditolak bila hak atau scope berubah sejak diminta. Permintaan, pembuatan, dan unduhan diaudit.
- Data yang belum dapat dihitung ditulis "belum tersedia", bukan nol.
- Role bawaan: Management (lihat, ekspor), HR Manager (lihat), Auditor (lihat, ekspor), Super Admin (lihat).

Belum dikerjakan: format XLSX, laporan terjadwal, uji data besar (pratinjau menghitung seluruh baris di memori).
