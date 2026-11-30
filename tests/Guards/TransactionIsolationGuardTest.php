<?php

/*
| Penguncian aplikasi dirancang untuk READ COMMITTED: kunci baris induk lalu periksa dan simpan. Di REPEATABLE READ (bawaan MySQL) pemeriksaan
| yang sama ikut mengunci celah dan berakhir deadlock saat dua orang menyimpan bersamaan. Perilakunya diuji di MySQL: composer test:concurrency.
*/

it('runs MySQL and MariaDB connections at read committed', function (string $connection) {
    expect(config("database.connections.{$connection}.isolation_level"))->toBe('READ COMMITTED');
})->with(['mysql', 'mariadb']);
