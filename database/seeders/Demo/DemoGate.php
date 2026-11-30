<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Client\Models\Client;
use App\Modules\Employee\Models\Employee;
use RuntimeException;

/**
 * Pintu seeder demo dan akun per role. Di local/testing bebas, dengan password bawaan "123". Di server (environment lain)
 * hanya bila DEMO_SERVER=true, DEMO_PASSWORD kuat, dan database belum berisi data asli: datanya tidak dapat dihapus
 * satu per satu, sehingga database server demo harus terpisah dan dibuang sebelum sistem dipakai sungguhan.
 */
final class DemoGate
{
    public const LOCAL_PASSWORD = '123';

    public const MIN_LENGTH = 12;

    public const DOMAIN = '@sms-hris.test';

    public static function onServer(): bool
    {
        return ! app()->environment('local', 'testing');
    }

    /** Password akun yang dibuat seeder; melempar bila seeder tidak boleh berjalan di lingkungan ini. */
    public static function password(): string
    {
        $password = (string) config('hris.demo.password');

        if (! self::onServer()) {
            return $password !== '' ? $password : self::LOCAL_PASSWORD;
        }

        if (! config('hris.demo.server')) {
            throw new RuntimeException('Di server, seeder demo hanya berjalan bila DEMO_SERVER=true di .env (khusus server uji dengan database yang akan dibuang).');
        }

        if (mb_strlen($password) < self::MIN_LENGTH) {
            throw new RuntimeException('Isi DEMO_PASSWORD di .env dengan minimal '.self::MIN_LENGTH.' karakter.');
        }

        return $password;
    }

    /** Di server, database harus masih kosong dari data asli, kecuali data demo memang sudah ada di sana. */
    public static function assertDisposableDatabase(): void
    {
        if (! self::onServer() || Client::query()->where('code', DemoContext::CLIENT)->exists()) {
            return;
        }

        $realAccounts = User::withTrashed()->where('email', 'not like', '%'.self::DOMAIN)->where('email', '!=', (string) config('hris.seed_admin.email'))->exists();

        if ($realAccounts || Employee::query()->exists() || Client::query()->exists()) {
            throw new RuntimeException('Database ini sudah berisi data asli (akun, karyawan, atau klien). Data demo hanya boleh masuk ke database terpisah yang masih kosong.');
        }
    }
}
