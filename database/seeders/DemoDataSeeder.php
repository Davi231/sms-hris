<?php

namespace Database\Seeders;

use App\Modules\Client\Models\Client;
use Database\Seeders\Demo\DemoActors;
use Database\Seeders\Demo\DemoAttendance;
use Database\Seeders\Demo\DemoContext;
use Database\Seeders\Demo\DemoGate;
use Database\Seeders\Demo\DemoHiring;
use Database\Seeders\Demo\DemoMonthClose;
use Database\Seeders\Demo\DemoServices;
use Database\Seeders\Demo\DemoSetup;
use Database\Seeders\Demo\DemoSuperAdmin;
use Database\Seeders\Demo\DemoTopUp;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * KHUSUS DEV DAN SERVER DEMO (lihat DemoGate): data dummy untuk semua menu, dengan riwayat absensi dari awal bulan lalu dan jadwal 30 hari ke depan.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *   DEMO_LAT=-6.2 DEMO_LNG=106.8 php artisan db:seed --class=DemoDataSeeder   # titik site di lokasi Anda
 *
 * Dijalankan lagi, ia hanya memperpanjang jadwal (dan memindahkan titik site bila DEMO_LAT/DEMO_LNG diisi).
 * Data dibuat lewat Action modul (aturan, approval, dan audit berlaku) dengan jam aplikasi dimundurkan. Pelakunya tiga
 * akun bantu `demo.*` yang dinonaktifkan sesudah selesai. Semua nama, angka, tarif, dan aturan di sini CONTOH, bukan
 * keputusan client (DEC-01..09). Ikut menjalankan DevAccountSeeder, dan memberi Super Admin semua akses (DemoSuperAdmin).
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        DemoGate::assertDisposableDatabase();
        $extending = Client::query()->where('code', DemoContext::CLIENT)->exists();

        $clock = Carbon::getTestNow();

        try {
            DB::transaction(function () use ($extending) {
                $demo = new DemoContext($this->command);
                $actors = new DemoActors($demo);
                $actors->open();

                if ($extending) {
                    (new DemoTopUp($demo))->run();
                } else {
                    (new DemoSetup($demo))->run();
                    (new DemoAttendance($demo))->run();
                    (new DemoMonthClose($demo))->run();
                    (new DemoServices($demo))->run();
                    (new DemoHiring($demo))->run();
                }

                $actors->close();

                if ((new DemoSuperAdmin)->grant()) {
                    $this->command?->warn('Super Admin database demo ini diberi semua akses, termasuk gaji dan pajak. Bila sedang masuk, masuk ulang.');
                }

                $demo->summary($extending);
            });
        } finally {
            Carbon::setTestNow($clock);
        }
    }
}
