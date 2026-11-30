# AUTH dan RBAC: cara kerja dan cara pakai

Modul: `app/Modules/Auth`, `app/Modules/Rbac`, irisan minimal `app/Modules/Config` (parameter) dan
`app/Support/Audit` (audit). Evaluasi akses ada di **satu tempat**: `app/Support/Scope/AccessEvaluator`.

## Evaluasi akses (PRD L.1)
Urutan: sesi/akun/MFA → permission `MODUL.aksi` → scope milik penugasan itu → field → status workflow dan
self-approval → feature flag → audit. Default deny, tidak ada izin implisit (termasuk Super Admin). Aksi satu
penugasan tidak pernah memakai scope atau field penugasan lain. Objek di luar scope = 404; tanpa izin = 403.

- Rute: `->middleware('can:PAY.approve')` (Gate memanggil evaluator untuk ability berbentuk `MODUL.aksi`).
- Objek: implementasikan `ScopedResource` (atribut `site`, `project`, `unit`, `region`, `owner_user_id`, `subject_user_id`, `resource`).
- Daftar/query: `AccessEvaluator::grantsFor($user, 'PAY.view')` mengembalikan penugasan beserta scope-nya.
- Field: `FieldFilter::apply(...)` membuang field terlarang (dihapus, bukan null).
- Tampilan (menu/tombol): `@access('RBAC.create')` atau `Access::allows()`: tanpa audit, hanya kosmetik.

## Login sederhana (CLAUDE.md "Keputusan pengguna yang menyimpang dari PRD")
- Satu formulir: email atau username + password + "Ingat saya". Hanya akun **Active** yang bisa masuk; pesan gagal sama untuk
  password salah, akun tidak ada, dan akun nonaktif. Percobaan dibatasi per identitas + IP; sesi diregenerasi; sukses dan gagal diaudit.
- Status akun hanya Active/Inactive. Menonaktifkan akun (`DeactivateUser`) menghapus semua sesinya, mengganti remember token, dan
  mencabut token API bila ada; `EnsureAccountActive` mengeluarkan sesi lama pada request berikutnya.
- Tanpa email dan tanpa token: admin membuat akun (`CreateUser`) atau mereset password (`ResetUserPassword`). Password sementara
  tampil SEKALI di respons POST, tidak disimpan/dicatat; pengguna wajib menggantinya (`RequirePasswordChange`) di Profil.
- "Lupa password?" hanya petunjuk menghubungi admin/HR.
- MFA admin tetap ada di kode, di belakang parameter `auth.admin_mfa_required` (default `false`).

## Menjalankan di lokal
```bash
php artisan migrate
php artisan db:seed                      # role dari PRD bagian L (semua Draft) + akun admin
php artisan rbac:bootstrap-admin admin@sms-hris.test   # Super Admin pertama, sekali saja
```
Bila `auth.admin_mfa_required` dinyalakan, login Super Admin meminta pendaftaran MFA. Buka `/settings/access`:
role → draf → reviu oleh orang lain → aktifkan → penugasan (hak kritis butuh persetujuan orang kedua).

## Yang perlu diketahui
- Role seed berstatus **Draft**: tidak ada hak berlaku sebelum direviu dan diaktifkan (TODO-DEC-08).
- Perubahan hak = versi baru; hanya versi aktif yang berlaku. Mengaktifkan versi, mencabut penugasan, atau
  menonaktifkan akun mencabut sesi terdampak (`users.session_epoch`) dan memaksa evaluasi ulang (`permission_version`).
- Kewenangan pemberi = `RBAC.assign` + cakupan scope (bukan harus memegang semua permission role itu), plus
  persetujuan orang kedua untuk role berpermission kritis atau berfield sensitif.
- Parameter keamanan (batas login, masa token, MFA) ada di `Parameters::defaults()` dan tabel `system_parameters`.
