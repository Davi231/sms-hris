<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Membuat akun admin awal. Aman dijalankan berulang: akun yang sudah ada tidak
 * diubah (password tidak direset).
 *
 * Akun ini aktif tetapi BELUM punya hak apa pun. Jadikan Super Admin pertama dengan:
 *   php artisan rbac:bootstrap-admin <email>
 * (login berikutnya meminta pendaftaran MFA). Super Admin mengelola konfigurasi dan akses,
 * bukan otomatis pembaca gaji atau keluhan rahasia.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('hris.seed_admin');

        if (User::where('email', $config['email'])->exists()) {
            $this->command?->warn("Admin {$config['email']} sudah ada; tidak diubah.");

            return;
        }

        $password = $config['password'];
        $generated = false;

        if (blank($password)) {
            // Di production password wajib dari env; tidak ada nilai bawaan.
            if (app()->isProduction()) {
                throw new \RuntimeException('SEED_ADMIN_PASSWORD wajib diisi di production.');
            }

            $password = Str::password(20);
            $generated = true;
        }

        $user = new User;
        $user->name = $config['name'];
        $user->email = $config['email'];
        $user->password = $password; // di-hash oleh cast 'hashed'
        $user->forceFill(['status' => 'active', 'password_changed_at' => now(), 'status_changed_at' => now()])->save();

        $this->command?->info("Admin dibuat: {$user->email}");

        if ($generated) {
            $this->command?->warn("Password (hanya ditampilkan sekali): {$password}");
        }
    }
}
