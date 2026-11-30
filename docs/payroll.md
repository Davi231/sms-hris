# BEN, TAX, PAY: payroll

**Kerangka saja.** Rumus, tarif, prorata, THR, pembulatan, pajak, dan BPJS belum diputuskan (DEC-04). Tidak ada tarif bawaan. Wajib parallel run dengan data client sebelum dipakai sungguhan.

## Alur periode
Dibuka → cut-off (snapshot) → dihitung → direview (bukan penghitung) → diajukan → disetujui (`pay.run`) → siapkan pembayaran → dibayar → rekonsiliasi → ditutup. Slip dipublikasikan sesudah disetujui. Buka kembali membatalkan persetujuan selama belum ada pembayaran atau publikasi; sesudahnya koreksi lewat **periode koreksi** yang menunjuk periode asal.

- **Pemisahan tugas:** penyetuju bukan pembuat, penghitung, atau penambah/pencabut komponen koreksi, dan harus boleh melihat nominal (juga lewat menu persetujuan umum). Penyiapan, ekspor bank, dan pencatatan pembayaran tidak boleh oleh mereka maupun penyetuju.
- **File bank:** setelah diunduh, periode tidak dapat dibuka kembali sampai Finance membatalkan file itu dengan alasan.
- **Cakupan karyawan:** yang aktif, ditambah yang keluar pada atau sesudah awal periode (hari kerja terakhir dari offboarding). Tanpa struktur gaji: tercantum sebagai diblokir. Bergabung sesudah periode: tidak tercantum.
- **Periode reguler** tidak boleh bertanggal tumpang tindih.
- **Arsip:** input, hasil, dan pembayaran disalin (`pay_revisions`, terenkripsi, tidak dapat diubah) sebelum dihitung ulang, dibuka kembali, atau file bank dibatalkan.

## Perhitungan `pay-1`
- Pendapatan = komponen struktur gaji + komponen variabel/koreksi + lembur (bila `pay.overtime_hourly_rate` diisi).
- Potongan = komponen potongan + iuran pekerja (benefit) + pajak + koreksi. Iuran pemberi kerja terpisah.
- **Diblokir:** lembur tanpa tarif, absensi/cuti belum diputuskan, pajak tidak tersedia (`pay.require_tax`), benefit tanpa parameter, hasil negatif.
- **Hanya peringatan (tidak dipotong):** absen, cuti tanpa upah, bergabung di tengah periode.

## Pajak
Profil per karyawan; aturan berversi (manual atau persentase tetap) diaktifkan orang kedua; hasil direviu orang selain penghitung.

## Benefit
Program berversi (persen/tetap, pekerja dan pemberi kerja), kepesertaan bertanggal efektif, rekonsiliasi dengan payroll.

## Akses
Nominal hanya bila izin, scope, dan field `employee.salary` berasal dari satu penugasan; struktur gaji hanya untuk karyawan dalam scope itu; ekspor bank hanya `PAY.payment` + field `employee.bank_account`; slip karyawan hanya milik sendiri sesudah terbit. Nominal terenkripsi di database, tidak masuk audit atau notifikasi. Super Admin tidak mendapat akses payroll/pajak.

## Belum dikerjakan
- Karyawan yang diblokir hanya dapat dibayar lewat komponen koreksi sesudah periode disetujui (SOP belum ada).
- Yang keluar atau bergabung di tengah periode dihitung gaji penuh dengan peringatan; koreksi manual sebelum disetujui (DEC-04).
- Pengubah struktur gaji masih dapat menyetujui periode yang memakainya.
- Periode yang salah tanggal tidak dapat diubah atau dibatalkan.
- Arsip perhitungan belum punya halaman.
THR, PPh 21 dan BPJS resmi, prorata, potongan absensi, format bank resmi, kop slip, uji bersamaan MySQL.
