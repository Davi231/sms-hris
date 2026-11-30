<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Approval\ApprovalEngine;
use App\Support\Scope\AccessEvaluator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Keadaan bersama antar bagian data demo: waktu, pelaku, objek yang sudah dibuat, dan pembantu. */
final class DemoContext
{
    public const CLIENT = 'DEMO-CLI';

    public const SITE = 'DEMO-SITE';

    public const ZONE = 'Asia/Jakarta';

    /** Username akun portal Employee => [nama, jenis kelamin, jabatan, keterangan untuk diuji]. */
    public const PEOPLE = [
        'karyawan' => ['Andi Pratama', 'male', 'DEMO-LDR', 'shift sehari penuh mulai hari ini: bisa clock in kapan saja'],
        'karyawan2' => ['Budi Santoso', 'male', 'DEMO-SEC', 'shift pagi 07.00-15.00; ada lembur, koreksi absensi menunggu'],
        'karyawan3' => ['Citra Lestari', 'female', 'DEMO-CLN', 'shift siang 15.00-23.00; pengajuan cuti menunggu'],
        'karyawan4' => ['Dewi Anggraini', 'female', 'DEMO-SEC', 'shift malam 23.00-07.00 (lintas hari)'],
        'karyawan5' => ['Eko Wahyudi', 'male', 'DEMO-CLN', 'hari ini libur: clock in ditolak'],
        'karyawan6' => ['Fitri Handayani', 'female', 'DEMO-CLN', 'hari ini cuti disetujui: clock in ditolak'],
        'karyawan7' => ['Gilang Ramadhan', 'male', 'DEMO-SEC', 'shift pagi; pengajuan keluar menunggu persetujuan'],
    ];

    public readonly CarbonImmutable $realNow;

    public readonly CarbonImmutable $today;

    /** Awal riwayat: tanggal 1 bulan lalu (bulan itu ditutup untuk KPI, payroll, dan tagihan). */
    public readonly CarbonImmutable $historyStart;

    public readonly CarbonImmutable $setupDay;

    public User $maker;

    public User $checker;

    public User $payer;

    public Project $project;

    public Site $site;

    /** @var array<string, int> kode jabatan => id */
    public array $positions = [];

    /** @var array<string, Employee> username => employee */
    public array $employees = [];

    /** @var array<string, User> username => akun */
    public array $users = [];

    /** @var array<string, Assignment> username => penempatan */
    public array $placements = [];

    public function __construct(public readonly ?Command $console)
    {
        $this->realNow = CarbonImmutable::now();
        $this->today = $this->realNow->setTimezone(self::ZONE)->startOfDay();
        $this->historyStart = $this->today->startOfMonth()->subMonthNoOverflow();
        $this->setupDay = $this->historyStart->subDays(3);
    }

    public function day(int $offset = 0): string
    {
        return $this->today->addDays($offset)->toDateString();
    }

    public function monthStart(): CarbonImmutable
    {
        return $this->today->startOfMonth();
    }

    /** Jam aplikasi dipindah ke waktu site; tidak pernah melewati waktu sekarang. */
    public function at(string $date, string $time = '09:00'): void
    {
        $this->travel($this->local($date, $time)->min($this->realNow));
    }

    public function now(): void
    {
        $this->travel($this->realNow);
    }

    public function local(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$time, self::ZONE)->utc();
    }

    public function travel(\DateTimeInterface $to): void
    {
        Carbon::setTestNow($to);
        app(AccessEvaluator::class)->flush();
    }

    public function key(): string
    {
        return 'demo-'.Str::uuid();
    }

    /** Menyetujui permintaan yang sedang menunggu untuk satu transaksi. */
    public function approve(Model $subject, ?User $actor = null): void
    {
        $request = ApprovalRequest::query()->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())
            ->where('status', 'in_review')->latest('id')->firstOrFail();

        app(ApprovalEngine::class)->decide($request, $actor ?? $this->checker, 'approve', null, $this->key());
    }

    public function photo(string $label): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'demo');
        $image = imagecreatetruecolor(640, 480);
        imagefill($image, 0, 0, imagecolorallocate($image, 22, 74, 150));
        imagestring($image, 5, 24, 24, 'CONTOH '.$label, imagecolorallocate($image, 255, 255, 255));
        imagestring($image, 3, 24, 52, Str::random(8), imagecolorallocate($image, 255, 255, 255));
        imagejpeg($image, $path, 80);

        return new UploadedFile($path, Str::slug($label).'.jpg', 'image/jpeg', null, true);
    }

    public function pdf(string $label): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($path, "%PDF-1.4\n% CONTOH {$label} ".Str::random(8)."\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");

        return new UploadedFile($path, Str::slug($label).'.pdf', 'application/pdf', null, true);
    }

    /** @return array{latitude: float, longitude: float, radius: int} titik site contoh (bawaan: Monas). TODO-DEC-02: radius resmi belum ada. */
    public static function location(): array
    {
        return [
            'latitude' => (float) (self::setting('DEMO_LAT', 'latitude') ?? -6.1753924),
            'longitude' => (float) (self::setting('DEMO_LNG', 'longitude') ?? 106.8271528),
            'radius' => (int) (self::setting('DEMO_RADIUS', 'radius') ?? 200),
        ];
    }

    public static function pointGiven(): bool
    {
        return self::setting('DEMO_LAT', 'latitude') !== null && self::setting('DEMO_LNG', 'longitude') !== null;
    }

    /** Dari baris perintah (menang) atau dari .env lewat config, juga saat config di-cache. */
    private static function setting(string $variable, string $key): ?string
    {
        $value = getenv($variable) ?: config('hris.demo.'.$key);

        return $value === null || $value === '' || $value === false ? null : (string) $value;
    }

    public function summary(bool $extending): void
    {
        $this->console?->newLine();
        // Password hanya benar untuk akun yang baru dibuat; saat memperpanjang jadwal tidak ada akun baru.
        $password = $extending ? 'tidak berubah' : DemoGate::shown();
        $this->console?->table(['Username', 'Karyawan', 'Untuk diuji'], collect(self::PEOPLE)->map(fn (array $p, string $u) => [$u, $p[0], $p[3]])->values()->all());
        $at = self::location();
        $this->console?->info("Titik site demo: {$at['latitude']}, {$at['longitude']} (radius {$at['radius']} m). Di luar radius, absensi tetap tercatat dan ditandai untuk ditinjau.");
        $this->console?->warn('Data contoh, hanya untuk dev atau server demo. Buang database ini sebelum sistem dipakai sungguhan.');

        if ($extending) {
            $this->console?->info('Password akun tidak berubah.');
        } else {
            $this->console?->info('PASSWORD SEMUA AKUN DEMO: '.$password);
            $this->console?->warn('Catat sekarang. Akun lain: superadmin, hr, hrmanager, payroll, supervisor, pelamar, klien.');
        }
    }
}
