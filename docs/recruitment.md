# ATS (bagian ATS-001): lowongan

Modul: `app/Modules/Recruitment` (kode PRD `ATS`). Baru subfitur ATS-001, dikerjakan lebih dulu karena Career membutuhkannya. Nilai sementara (DEC-05, DEC-08) ada di `docs/decisions.md`.

## Model dan alur
`ats_vacancies`: dibuat dari permintaan tenaga **disetujui**. Draf → diajukan → terbit (disetujui orang lain, `ats.vacancy`) atau dikembalikan/ditolak. Terbit → ditutup; draf → dibatalkan. Selalu beralasan, tidak dihapus.

- Jumlah posisi tidak melebihi sisa permintaan tenaga (lowongan aktif lain dikurangkan).
- Terbuka untuk publik hanya bila terbit dan hari ini (WIB) di antara tanggal buka dan tutup.
- Isi yang sudah terbit tidak diubah: tutup lalu buat baru.
- `VacancyBoard` memberi Career hanya kolom publik; nama klien, proyek, dan site tidak pernah ikut.

## Akses
| Tindakan | Izin |
|---|---|
| Lihat | `ATS.view` menurut scope (proyek, site, wilayah, atau `resource:vacancy`) |
| Buat, ubah, ajukan | `ATS.create` / `ATS.update` / `ATS.submit` |
| Setujui, kembalikan, tolak | `ATS.approve` |
| Tutup atau batalkan | `ATS.update` atau `ATS.approve` |

Membuat lowongan butuh scope perusahaan, proyek, site, atau wilayah: penugasan `resource:vacancy` baru bisa dipakai sesudah lowongannya ada.

## Belum dikerjakan
ATS-002..005 (penyaringan, tahap, wawancara, penawaran, konversi ke karyawan), unduh CV oleh Recruitment, perpanjangan tanggal tutup.

## Yang perlu dijalankan
```bash
php artisan migrate
php artisan db:seed      # permission, domain audit "recruitment", workflow ats.vacancy
npm run build
```

## ATS-002..005 (ditambahkan 2026-11-30)
- Tahap seleksi per jenis layanan atau bawaan (`/recruitment/stages`); tahap dibuang = dinonaktifkan, riwayat menyimpan namanya.
- Pindah tahap, tolak, dan proses ulang selalu beralasan (`ATS.screen`).
- Wawancara (`ATS.schedule`): jadwal WIB, hasil dicatat; pelamar melihat jadwal di halaman lamarannya.
- Penawaran: draf → diajukan → disetujui orang lain (`ats.offer`) → pelamar menerima atau menolak sendiri, atau dicatat Recruitment beserta bukti. Lewat batas tidak dapat dijawab.
- Perekrutan (`ATS.approve`): butuh penawaran diterima dan sisa kuota lowongan; membuat employee **draf sekali** (percobaan ulang memberi orang yang sama); orang dengan email/telepon sama harus ditautkan lewat nomor karyawan. Unit mengikuti pemilik jabatan.
- Recruitment mengunduh CV dengan `CAR.download` (diaudit).
