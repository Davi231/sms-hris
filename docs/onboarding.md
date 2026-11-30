# ONB: onboarding

Modul: `app/Modules/Onboarding`. Proses dibuka otomatis saat kandidat direkrut (satu per karyawan) atau manual.

Checklist per jenis layanan (`/onboarding/requirements`): manual, atau otomatis (kontrak bertanda tangan, akun terhubung, data divalidasi). Pengecualian resmi butuh `ONB.approve` dan alasan.

Baru → checklist → terverifikasi (`ONB.approve`) → siap → aktif (`ONB.approve`, mulai tanggal masuk, data karyawan sudah divalidasi). Akun dan validasi data dikerjakan di modul Karyawan; penempatan dibuat sesudah aktif.
