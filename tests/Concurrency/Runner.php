<?php

namespace Tests\Concurrency;

use App\Modules\Kpi\Database\Seeders\KpiSeeder;
use App\Modules\Manpower\Database\Seeders\ManpowerSeeder;
use App\Modules\Performance\Database\Seeders\PerformanceSeeder;
use App\Modules\Work\Database\Seeders\WorkSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Support\ApprovalFixtures;
use Tests\Support\OvertimeFixtures;
use Throwable;

/**
 * Tiga peran satu skrip: peluncur (membuat dan menghapus database sementara), suite (migrasi dan skenario), dan proses anak (satu Action).
 * Dua proses anak menjalankan Action pada saat yang sama; jeda sesudah kueri pertama pada tabel yang ditentukan membuat keduanya benar-benar
 * bertabrakan.
 */
final class Runner
{
    private const SUFFIX = '_concurrency_tmp';

    /** Waktu tetap seluruh skenario: Senin 07.30 WIB. */
    public const NOW = '2026-11-02 00:30:00';

    private const DELAY_MICROSECONDS = 600000;

    private const BOOT_SECONDS = 2.0;

    public function __construct(private readonly string $root, private readonly string $script) {}

    /** @param list<string> $arguments */
    public function main(array $arguments): int
    {
        return match ($arguments[0] ?? '') {
            '--suite' => $this->suite((int) $arguments[1], $arguments[2]),
            '--child' => $this->child(json_decode($arguments[1], true, flags: JSON_THROW_ON_ERROR)),
            default => $this->launch((int) ($arguments[0] ?? 5) ?: 5, $arguments[1] ?? ''),
        };
    }

    private function launch(int $rounds, string $filter): int
    {
        $app = $this->boot();
        $connection = config('database.default');

        if (! $app->environment(['local', 'testing']) || ! in_array(config("database.connections.{$connection}.driver"), ['mysql', 'mariadb'], true) || $app->configurationIsCached()) {
            return $this->abort('hanya untuk APP_ENV local/testing, MySQL/MariaDB, tanpa config:cache.');
        }

        $database = substr((string) config("database.connections.{$connection}.database"), 0, 64 - strlen(self::SUFFIX)).self::SUFFIX;

        if (! preg_match('/^[A-Za-z0-9_]+$/', $database) || DB::table('information_schema.schemata')->where('schema_name', $database)->exists()) {
            return $this->abort("database {$database} sudah ada atau namanya tidak sah; periksa dan hapus sendiri bila sisa uji sebelumnya.");
        }

        $files = sys_get_temp_dir().'/sms-concurrency-'.bin2hex(random_bytes(4));
        DB::statement("create database `{$database}` character set utf8mb4 collate utf8mb4_unicode_ci");

        try {
            $environment = array_merge(getenv(), ['DB_DATABASE' => $database, 'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'database', 'CONCURRENCY_FILES' => $files]);
            $process = proc_open([PHP_BINARY, $this->script, '--suite', (string) $rounds, $filter], [1 => STDOUT, 2 => STDERR], $pipes, $this->root, $environment);

            return proc_close($process);
        } finally {
            DB::statement("drop database `{$database}`");
            $this->remove($files);
            echo "database sementara {$database} dihapus".PHP_EOL;
        }
    }

    private function suite(int $rounds, string $filter): int
    {
        $this->bootIsolated();
        Artisan::call('migrate', ['--force' => true]);
        Carbon::setTestNow(self::NOW);

        // Pembantu test tidak boleh di-boot dua kali: rantai OVT sudah mencakup ORG sampai LEV.
        OvertimeFixtures::boot();
        (new ManpowerSeeder)->run();

        foreach ([WorkSeeder::class, KpiSeeder::class, PerformanceSeeder::class] as $seeder) {
            (new $seeder)->run();
        }

        Storage::fake('work');
        Storage::fake('performance');

        foreach (['emp.identity', 'emp.bank'] as $type) {
            ApprovalFixtures::workflow([[1, 'Persetujuan HR Manager', 'EMP.approve']], $type);
        }

        $race = new Race(fn (array $jobs) => $this->race($jobs));
        $scenarios = (new Scenarios\Foundation($race))->all() + (new Scenarios\Workforce($race))->all() + (new Scenarios\Performance($race))->all();
        $failed = 0;
        $ran = 0;

        echo 'isolasi: '.DB::selectOne('select @@transaction_isolation as i')->i.PHP_EOL;

        foreach ($scenarios as $name => $scenario) {
            if ($filter !== '' && ! str_contains($name, $filter)) {
                continue;
            }

            [$passed, $collided, $retried, $seen, $states] = [0, 0, 0, [], []];
            $ran++;

            for ($round = 0; $round < $rounds; $round++) {
                Carbon::setTestNow(self::NOW);

                try {
                    [$ok, $results, $state] = $this->attempt($scenario, $retried);
                } catch (Throwable $e) {
                    [$ok, $results, $state] = [false, [], 'persiapan gagal: '.class_basename($e).' '.mb_substr($e->getMessage(), 0, 200)];
                }

                $passed += $ok ? 1 : 0;
                $states[$state] = ($states[$state] ?? 0) + 1;
                $collided += $this->collided($results) ? 1 : 0;

                foreach ($results as $index => $result) {
                    $label = 'proses '.($index + 1).' '.$result['status'].(isset($result['detail']) ? " ({$result['detail']})" : '');

                    // Proses yang berjalan lama menandakan mesin terhenti (mis. tidur), bukan sekadar menunggu kunci sebentar.
                    if ($result['status'] === 'error' && isset($result['started'])) {
                        $label .= ' ['.round($result['ended'] - $result['started']).' dtk]';
                    }
                    $seen[$label] = ($seen[$label] ?? 0) + 1;
                }
            }

            $failed += $passed === $rounds ? 0 : 1;
            echo ($passed === $rounds ? 'LULUS' : 'GAGAL')." {$passed}/{$rounds} | bertabrakan {$collided}/{$rounds} | {$name}".($retried > 0 ? " (persiapan diulang {$retried}x)" : '').PHP_EOL;

            if ($passed !== $rounds) {
                echo '   hasil proses: '.mb_substr((string) json_encode($seen, JSON_UNESCAPED_UNICODE), 0, 500).PHP_EOL.'   keadaan: '.json_encode($states, JSON_UNESCAPED_UNICODE).PHP_EOL;
            }
        }

        echo "skenario: {$ran}, gagal: {$failed}".PHP_EOL;

        return $failed === 0 && $ran > 0 ? 0 : 1;
    }

    /**
     * Data uji memakai kode acak. Bila kebetulan kembar saat persiapan, balapannya belum berjalan: skenario disiapkan ulang.
     *
     * @return array{bool, list<array<string, mixed>>, string}
     */
    private function attempt(callable $scenario, int &$retried): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $scenario();
            } catch (ValidationException|UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }

                $retried++;
            }
        }
    }

    /** @param array<string, mixed> $job */
    private function child(array $job): int
    {
        $this->bootIsolated();
        Carbon::setTestNow($job['now'] ?? self::NOW);

        foreach (['attendance', 'leave', 'overtime', 'work', 'performance'] as $disk) {
            config(["filesystems.disks.{$disk}.root" => getenv('CONCURRENCY_FILES').'/'.getmypid()."/{$disk}"]);
        }

        $delayed = false;
        DB::listen(function ($query) use (&$delayed, $job) {
            if (! $delayed && DB::transactionLevel() > 0 && str_contains($query->sql, 'from `'.$job['delay_after'].'`')) {
                $delayed = true;
                usleep(self::DELAY_MICROSECONDS);
            }
        });
        $late = microtime(true) > $job['start_at'];

        while (microtime(true) < $job['start_at']) {
            usleep(500);
        }

        usleep($job['wait'] ?? 0); // memaksa urutan: proses ini mulai belakangan
        $started = microtime(true);

        try {
            $result = app(Operations::class)->run($job, 'concurrency-'.bin2hex(random_bytes(8)));
            $outcome = ['status' => $result === null ? 'null' : 'ok'];
        } catch (ValidationException $e) {
            $outcome = ['status' => 'validation', 'detail' => implode(',', array_keys($e->errors()))];
        } catch (Throwable $e) {
            $outcome = ['status' => 'error', 'detail' => class_basename($e).': '.mb_substr($e->getMessage(), 0, 140)];
        }

        echo 'RESULT '.json_encode($outcome + ['started' => $started, 'ended' => microtime(true), 'delayed' => $delayed, 'late' => $late]).PHP_EOL;

        return 0;
    }

    /** @param list<array<string, mixed>> $jobs @return list<array<string, mixed>> */
    private function race(array $jobs): array
    {
        $startAt = microtime(true) + self::BOOT_SECONDS;
        $running = [];

        foreach ($jobs as $job) {
            $process = proc_open([PHP_BINARY, $this->script, '--child', json_encode($job + ['start_at' => $startAt])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->root);
            $running[] = [$process, $pipes];
        }

        return array_map(function (array $entry) {
            [$process, $pipes] = $entry;
            [$out, $err] = [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])];
            proc_close($process);

            return preg_match('/^RESULT (.+)$/m', $out, $found) ? json_decode($found[1], true) : ['status' => 'crash', 'detail' => mb_substr($out.$err, -300)];
        }, $running);
    }

    /** Kedua proses berjalan pada rentang waktu yang sama dan siap tepat waktu. */
    private function collided(array $results): bool
    {
        if (count($results) !== 2 || ! isset($results[0]['started'], $results[1]['started'])) {
            return false;
        }

        [$a, $b] = $results;

        return $a['started'] < $b['ended'] && $b['started'] < $a['ended'] && ! $a['late'] && ! $b['late'];
    }

    private function boot(): Application
    {
        $app = require $this->root.'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    /** Suite dan proses anak menolak jalan bila tidak benar-benar memakai database dan cache sementara. */
    private function bootIsolated(): void
    {
        $this->boot();

        if (! str_ends_with((string) DB::selectOne('select database() as d')->d, self::SUFFIX) || config('cache.default') !== 'array') {
            throw new RuntimeException('DIBATALKAN: bukan database atau cache sementara.');
        }
    }

    private function abort(string $reason): int
    {
        fwrite(STDERR, "DIBATALKAN: {$reason}".PHP_EOL);

        return 2;
    }

    private function remove(string $directory): void
    {
        if (is_dir($directory)) {
            (new Filesystem)->deleteDirectory($directory);
        }
    }
}
