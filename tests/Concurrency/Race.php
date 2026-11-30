<?php

namespace Tests\Concurrency;

use Closure;

/** Menjalankan beberapa pekerjaan bersamaan dan memeriksa hasilnya. */
final class Race
{
    public function __construct(private readonly Closure $runner) {}

    /** @param list<array<string, mixed>> $jobs @return list<array<string, mixed>> */
    public function run(array $jobs): array
    {
        return ($this->runner)($jobs);
    }

    /** Semua proses berhasil. */
    public function allOk(array $results): bool
    {
        return collect($results)->every(fn (array $r) => $r['status'] === 'ok');
    }

    /** Tepat satu berhasil dan sisanya ditolak dengan pesan yang wajar, bukan galat server. */
    public function oneWins(array $results): bool
    {
        return collect($results)->pluck('status')->sort()->values()->all() === ['ok', 'validation'];
    }

    /** Tidak ada galat server (deadlock, pelanggaran indeks unik, proses mati). */
    public function noServerError(array $results): bool
    {
        return collect($results)->every(fn (array $r) => in_array($r['status'], ['ok', 'validation'], true));
    }
}
