# ASM: penilaian kandidat

Modul: `app/Modules/Assessment`. Rubrik berversi dengan bobot total 100%; penilai ditugaskan per kandidat dan hanya membuka tugasnya.

Ditugaskan → diisi → dikirim → Final atau dikembalikan oleh peninjau lain (`asm.result`, `ASM.approve`) beserta rekomendasi dan alasan. Kriteria kosong = belum lengkap (bukan nol). Final hanya berubah lewat buka ulang beralasan (`ASM.review`). Rekomendasi **tidak** mengubah status kandidat; keputusan tetap di ATS. Perbandingan hanya untuk peninjau.

Menjalankan: `php artisan migrate && php artisan db:seed`.
