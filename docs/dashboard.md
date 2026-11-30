# DASH: dasbor

- Beranda Management (`/management`) menampilkan dasbor bila pengguna memegang `DASH.view`; selain itu hanya sambutan.
- Kartu: karyawan aktif, site aktif, proyek aktif, hadir/berjadwal; donat distribusi kelompok layanan (tanpa penempatan = Internal); tren 7 hari; pengajuan menunggu keputusan pengguna.
- Drill-down `/dashboard/{metrik}` (`DASH.drill_down`) dan ekspor CSV (`DASH.export`, tercatat audit) memakai kueri yang sama dengan kartu, jadi jumlahnya sama. Tiap izin membatasi scope sendiri (irisan).
- Karyawan aktif ditentukan dari `activated_at`/`deactivated_at` terhadap tanggal filter. Site dan proyek memakai status saat ini.
- Tanpa jadwal terbit: "belum tersedia", bukan nol. Definisi hadir/berjadwal sementara (TODO-DEC-02).
- Role bawaan: Management (lihat, drill, ekspor), Operations Manager dan Site Supervisor (lihat, drill), Super Admin (lihat). TODO-DEC-08.

Belum dikerjakan: cache agregat untuk data besar, uji performa.
