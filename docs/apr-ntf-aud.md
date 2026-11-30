# APR, NTF, AUD: cara kerja dan cara pakai

Fondasi bersama untuk semua modul domain. Kontrak ada di `app/Support/Approval` (`Approvable`, `ApprovalEngine`), `app/Support/Audit`
(`AuditLogger`) dan `app/Modules/Notification` (`Notifier`). Nilai yang belum diputuskan client ada di `docs/decisions.md`.

## APR: persetujuan
**Mendaftarkan jenis transaksi** (modul domain, saat boot): `app(ApprovalTypes::class)->register('payroll.batch')`, label di `apr::apr.types.payroll.batch`
(atau lang modul). Model transaksi mengimplementasikan `Approvable` dan menerapkan status pada event `ApprovalSubmitted` / `ApprovalFinalized`
(listener sinkron: berjalan di dalam transaksi yang sama).

**Alur kode**
```php
$engine = app(ApprovalEngine::class);
$request = $engine->submit($subject, 'payroll.batch', $creator, 'Batch Maret', $idempotencyKey); // snapshot workflow dibekukan
$engine->decide($request, $actor, 'approve'|'reject'|'return', $reason, $key, $expectedLockVersion);
$engine->cancel($request, $actor, $reason, $key);
```
- Workflow berversi per jenis + scope; yang berlaku = scope paling spesifik (resource > site > project > unit > region > company), versi efektif tertinggi.
  Perubahan = draf (`APR.configure`) yang diaktifkan orang lain (`APR.publish`, maker-checker). Versi lama `retired`, tidak dihapus.
- Approver = pemegang permission langkah + scope transaksi. Posisi sama = paralel (semua slot wajib); posisi berbeda = berurutan.
- Delegasi atas nama sendiri, dibatasi jenis transaksi dan periode; delegate tidak menyetujui transaksinya sendiri. Fallback resmi (`APR.fallback`)
  hanya bila tidak ada approver aktif yang berhak; tidak pernah auto-approve.
- Konkurensi: row lock + `lock_version` + indeks unik keputusan; dua approver bersamaan menghasilkan satu keputusan, yang lain mendapat konflik.
  Uji paralel sungguhan butuh MySQL (suite memakai sqlite memori).
- Halaman: `/approvals` (tugas, pengajuan saya, histori bila `APR.history`), `/approvals/{id}` (404 bila bukan pemohon/pemegang tugas/peserta/pembaca histori
  dalam scope), `/approvals/delegations`, `/settings/approvals/workflows`.

## NTF: notifikasi
Inbox adalah sumber kebenaran; email (dimatikan, `ntf.email_enabled`) hanyalah kanal tambahan dengan retry terbatas. `Notifier::notify($event, $penerima, $params, $link, $dedupKey)`
menulis setelah commit dan tidak pernah melempar, jadi kegagalan notifikasi tidak membatalkan transaksi. Isi hanya parameter yang diizinkan `ContentGuard`
(tanpa nominal atau dokumen sensitif) dan dirender dengan locale penerima. Pengingat: implementasikan `ReminderSource` dan tag `ntf.reminder_sources`.

## AUD: audit
`AuditLogger::record(..., critical: true)` melempar `AuditFailedException` sehingga transaksi pemanggil dibatalkan; `critical: false` tidak pernah memblokir.
Tabel append-only (event model, query builder, trigger MySQL). Pembaca dibatasi `audit_domain` + rentang waktu (`aud.view_window_days`); ekspor butuh `AUD.export`.
Tanpa rantai hash; retensi belum diputuskan (`aud.retention_months` null). Lampiran unduhan audit (AUD-003) menunggu DOC.

## Yang perlu dijalankan di lokal
```bash
php artisan migrate        # audit, notification, approval, simplify_account_status
php artisan db:seed        # RbacSeeder (permission APR/NTF/AUD), NotificationSeeder (aturan pengingat)
```
