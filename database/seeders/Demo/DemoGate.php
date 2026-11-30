<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Client\Models\Client;
use App\Modules\Employee\Models\Employee;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Aturan seeder demo dan akun per role. Seeder dapat dijalankan langsung, juga di server, tanpa pengaturan .env.
 * Password: di local/testing "123"; di server DEMO_PASSWORD bila minimal 12 karakter, selain itu dibuat acak dan
 * ditampilkan saat akun dibuat. Di server database juga harus belum berisi data asli: data demo tidak dapat dihapus
 * satu per satu.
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

    /** Password akun yang dibuat seeder. Password acak sama selama satu kali jalan. */
    public static function password(): string
    {
        $configured = (string) config('hris.demo.password');

        if (! self::onServer()) {
            return $configured !== '' ? $configured : self::LOCAL_PASSWORD;
        }

        if (mb_strlen($configured) >= self::MIN_LENGTH) {
            return $configured;
        }

        if (config('hris.demo.generated') === null) {
            config(['hris.demo.generated' => Str::password(14, symbols: false)]);
        }

        return config('hris.demo.generated');
    }

    /** Password untuk dicetak: yang dari .env di server tidak ditulis ke layar atau log. */
    public static function shown(): string
    {
        return self::onServer() && self::password() === (string) config('hris.demo.password') ? '(DEMO_PASSWORD)' : self::password();
    }

    public static function configuredTooShort(): bool
    {
        $configured = (string) config('hris.demo.password');

        return self::onServer() && $configured !== '' && mb_strlen($configured) < self::MIN_LENGTH;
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
