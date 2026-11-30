# REI: reimbursement

- Karyawan (`/employee/reimbursements`) mengajukan klaim dengan kategori, tanggal, nominal, dan bukti (wajib); klaim dikembalikan dapat diajukan ulang.
- Penanda otomatis: bukti sama, klaim kembar (kategori, tanggal, nominal), melebihi batas. Penanda tidak menolak; penyetuju yang memutuskan.
- Alur: diajukan → disetujui/ditolak/dikembalikan (`rei.claim`, `REI.approve`) → menunggu pembayaran → dibayar.
- Pembayaran lewat **finance** (catat referensi) **atau payroll** (menjadi komponen periode terbuka; ditandai dibayar saat pembayaran gaji dicatat). Satu bukti hanya dapat masuk pembayaran sekali (dijaga di database). Pembayar bukan pemohon maupun penyetuju.
- Tarik dari antrean: finance kapan saja sebelum dibayar; payroll setelah komponennya dicabut, atau bila periode itu pasti tidak akan membayar karyawan tersebut (sudah dibayar/terbit dan karyawan tidak punya hasil yang dapat dibayar). Hanya pemegang `PAY.adjust` atas periode itu.
- Klaim disetujui yang belum masuk pembayaran dapat dibatalkan pemegang `REI.approve` dengan alasan (bukan pemohon).
- Batas kategori bertanggal efektif; yang dipakai batas pada tanggal biaya. Pengajuan sebelum diajukan ulang disimpan sebagai riwayat.
- Mengunduh bukti di Management memerlukan `REI.download` (Finance, HR Manager); pemohon dapat membuka buktinya sendiri.
- Sementara: batas kategori kosong, tidak kena pajak (TODO-DEC-04).

Belum dikerjakan: draf klaim, beberapa bukti per klaim, ekspor, unduh bukti versi lama. Struk yang difoto ulang hanya ditandai klaim kembar, tidak diblokir.
