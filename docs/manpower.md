# MAN: kebutuhan tenaga

Modul: `app/Modules/Manpower` (kode PRD `MAN`). Nilai yang belum diputuskan (DEC-01, DEC-08) ada di `docs/decisions.md`.

## Model
- **Kuota resmi tetap milik PRO** (`project_quotas`, disahkan). MAN tidak membuat sumber angka kedua.
- `manpower_requests`: pesanan mengisi kekurangan (proyek, jabatan, site opsional, jumlah, target, alasan; jenis `new` | `replacement`). Nomor `MPR-00001`.
- `manpower_fills`: tautan penempatan ke permintaan (satu penempatan satu tautan aktif; melepas tidak menghapus).
- `manpower_changes`: riwayat append-only.

## Pemenuhan (`FulfillmentReader`)
Kekurangan = max(0, kuota − employee unik dengan penempatan pada tanggal itu). Persentase = terisi / kuota; kuota 0 = N/A. Tanpa kuota = "belum tersedia" (bukan nol).

**Kuota "semua site" dan per site untuk jabatan yang sama tidak boleh dicampur** (ditolak PRO saat simpan, ajukan, dan disetujui). Pindah cara: nolkan kuota lama mulai tanggal efektif yang sama. Data campuran yang terlanjur ada tampil "belum dapat dihitung".

## Alur
Draft → (`SubmitManpowerRequest`, approval `man.request`) Menunggu → Disetujui → *Terisi sebagian / Terisi* (dihitung) → `CloseManpowerRequest` → Ditutup. Draf atau dikembalikan dapat dibatalkan; yang menunggu approval dibatalkan lewat menu Persetujuan.

- Jumlah tidak boleh melebihi kekurangan pada tanggal target (dikurangi kursi permintaan terbuka lain), kecuali pemegang `MAN.review` memberi alasan. Diperiksa ulang saat disetujui; bila kekurangan berubah atau tanggal target sudah lewat, approval ditolak dan permintaan perlu dikembalikan.
- Terisi = penempatan tertaut yang **berjalan**, per employee unik. Penautan dilakukan manual dari halaman permintaan.
- **Penggantian** (`CreateReplacement`): 1 kursi untuk satu penempatan tertaut yang berakhir atau akan berakhir; target setelah tanggal selesainya. Kursinya pindah dari permintaan asal (tidak dihitung ganda) dan kembali bila penggantian ditolak atau dibatalkan.

## Overfill pada penempatan
`QuotaCeiling` terpasang di ASN: penempatan baru, mutasi, perpanjangan, dan pemulihan mutasi yang membuat slot melampaui kuota pada tanggal mana pun ditolak, kecuali pelaku pemegang `MAN.review` mengisi alasan (dicatat di riwayat dan audit penempatan). Slot tanpa kuota atau berkuota campuran tidak dibatasi. Serah terima yang tumpang tindih juga butuh izin ini.

## Dipakai modul berikutnya
| Modul | Cara memakai |
|---|---|
| ATS | `ManpowerGate::assertCanOpenVacancy($request)` sebelum membuat atau mempublikasikan lowongan; simpan id permintaan (MAN → ATS) |
| DASH, RPT | `FulfillmentReader::lines($project, $tanggal)` |

Sudah terhubung: PRO (penghalang penutupan, lepas site, pemendekan periode, aturan kuota), ASN (plafon), ORG (jabatan dipakai), APR, AUD.

## Akses
| Izin | Boleh |
|---|---|
| `MAN.view` | melihat pemenuhan dan permintaan dalam scope |
| `MAN.submit` / `MAN.manage` | buat, ubah, ajukan, batal, tautkan, buat penggantian |
| `MAN.manage` | menutup |
| `MAN.review` | menyetujui, melebihi kekurangan, melampaui kuota penempatan |

- Scope: company, proyek, site, wilayah. Permintaan tanpa site hanya terjangkau scope proyek atau company; scope site/wilayah hanya melihat baris sitenya.
- Penautan juga butuh hak melihat penempatan (`ASN.view`); nama employee disembunyikan tanpa izin itu.
- Recruitment Staff/Manager berscope `resource:vacancy` **belum melihat apa pun** sampai ATS menghubungkan lowongan ke permintaan.

## UI
`/manpower` (tab Pemenuhan dan Permintaan), `/manpower/create`, `/manpower/{id}`. Approval di menu Persetujuan.

## Belum dikerjakan
- Membuat dan menerbitkan lowongan (ATS).
- Penggantian tidak dibuat otomatis saat karyawan keluar; halaman permintaan hanya menandai "Perlu pengganti".

## Yang perlu dijalankan di lokal
```bash
php artisan migrate
php artisan db:seed      # ManpowerSeeder: workflow man.request; permission MAN.view; domain audit "manpower"
npm run build            # atau npm run dev
```
Role yang sudah diaktifkan atau diubah manual tidak ditimpa seeder: tambahkan `MAN.*` lewat halaman role.
