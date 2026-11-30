<?php

use Tests\Concurrency\Runner;

/*
| Uji bersamaan di MySQL sungguhan. Test Pest memakai SQLite yang tidak mengunci baris, sehingga deadlock dan balapan data hanya terlihat di sini.
|
|   composer test:concurrency                       semua skenario, 5 putaran
|   php tests/Concurrency/run.php 20 "OVT"          20 putaran, hanya nama yang memuat "OVT"
|
| Membuat database sementara `<nama database>_concurrency_tmp`, menjalankan skenario, lalu menghapusnya. Menolak jalan di luar APP_ENV
| local/testing, di luar MySQL/MariaDB, saat konfigurasi di-cache, atau bila database sementara itu sudah ada. Database aplikasi tidak disentuh.
*/

require __DIR__.'/../../vendor/autoload.php';

exit((new Runner(dirname(__DIR__, 2), __FILE__))->main(array_slice($argv, 1)));
