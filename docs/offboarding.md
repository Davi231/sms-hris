# OFF: offboarding

- HR mengajukan (`/offboarding`) → disetujui HR Manager → penyelesaian kewajiban → penyelesaian akhir → sudah keluar → diarsipkan. Karyawan melihat statusnya di `/employee/offboarding`.
- **Sesudah hari kerja terakhir lewat** (perintah `off:apply` harian, tombol "Cabut akses", atau langsung saat persetujuan bila tanggalnya sudah lewat): penempatan diakhiri pada tanggal itu, karyawan nonaktif, akun mati dan seluruh sesi dicabut. Tidak ada data yang dihapus.
- Checklist: butir manual (`off.checklist`) dan otomatis (aset, tiket, klaim, jadwal sesudah tanggal keluar, penempatan, akses). Mengesampingkan butir perlu `OFF.approve` dan alasan.
- Penyelesaian akhir dikirim ke payroll dan direviu orang lain (`OFF.settle`). **Tidak ada perhitungan pesangon** (DEC-04). Selesai hanya bila akses dicabut, penyelesaian direviu, dan checklist tuntas.
- Sementara (TODO-DEC-08): mantan karyawan tidak lagi bisa membuka slip lama karena akunnya mati.

Belum dikerjakan: surat keterangan kerja, pembersihan jadwal otomatis, retensi.
