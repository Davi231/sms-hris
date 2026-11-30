<?php

namespace App\Modules\Config;

use App\Modules\Config\Models\SystemParameter;
use App\Support\Time\BusinessDate;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Pembaca parameter sistem (irisan minimal modul CFG). Urutan: baris tabel yang
 * efektif pada tanggal itu (versi tertinggi), lalu nilai bawaan aman di bawah.
 * Kunci yang tidak dikenal ditolak agar salah ketik tidak diam-diam jatuh ke default.
 *
 * Perubahan nilai lewat modul CFG (draf -> validated -> approved); lihat Actions.
 */
class Parameters
{
    /**
     * Nilai bawaan AMAN, belum diputuskan client. Setiap entri mencatat DEC pemiliknya;
     * saat diputuskan, ubah nilai (lewat baris tabel), hapus penanda, dan catat di docs/decisions.md.
     *
     * @return array<string, array{value: mixed, dec: string, note: string}>
     */
    private function baseDefaults(): array
    {
        return [
            // TODO-DEC-08: batas percobaan login dan kunci sementara
            'auth.login.max_attempts' => ['value' => 5, 'dec' => 'DEC-08', 'note' => 'Percobaan gagal per identitas+IP sebelum dikunci', 'min' => 1, 'max' => 50, 'critical' => true],
            'auth.login.lockout_minutes' => ['value' => 15, 'dec' => 'DEC-08', 'note' => 'Lama kunci setelah batas percobaan', 'min' => 1, 'max' => 1440, 'critical' => true],
            'auth.login.max_attempts_per_ip' => ['value' => 20, 'dec' => 'DEC-08', 'note' => 'Percobaan gagal per IP (semua identitas) per jendela kunci', 'min' => 1, 'max' => 500, 'critical' => true],
            // TODO-DEC-08: kebijakan password
            'auth.password.min_length' => ['value' => 8, 'dec' => 'DEC-08', 'note' => 'Panjang password minimum (keputusan pemilik proyek; belum disahkan client)', 'min' => 8, 'max' => 128, 'critical' => true],
            // TODO-DEC-08: MFA admin (AUTH-004) tetap ada tetapi dimatikan sampai client memutuskan
            'auth.admin_mfa_required' => ['value' => false, 'dec' => 'DEC-08', 'note' => 'Wajib MFA untuk role yang menandainya (requires_mfa); default mati', 'critical' => true],
            'auth.mfa.totp_window' => ['value' => 1, 'dec' => 'DEC-08', 'note' => 'Toleransi langkah TOTP (30 dtk) ke kiri/kanan', 'min' => 0, 'max' => 3, 'critical' => true],
            'auth.mfa.recovery_codes' => ['value' => 8, 'dec' => 'DEC-08', 'note' => 'Jumlah recovery code per pendaftaran', 'min' => 4, 'max' => 20, 'critical' => true],
            'auth.mfa.max_attempts' => ['value' => 5, 'dec' => 'DEC-08', 'note' => 'Percobaan kode MFA salah per menit', 'min' => 1, 'max' => 20, 'critical' => true],
            'auth.mfa.issuer' => ['value' => 'SMS HRIS', 'dec' => 'DEC-08', 'note' => 'Nama yang tampil di aplikasi authenticator', 'max' => 50, 'critical' => true],
            // TODO-DEC-08: notifikasi (kanal luar dimatikan sampai client memutuskan; retry terbatas)
            'ntf.email_enabled' => ['value' => false, 'dec' => 'DEC-08', 'note' => 'Kanal email notifikasi (SMTP belum diputuskan)', 'critical' => false],
            'ntf.retry.max_attempts' => ['value' => 3, 'dec' => 'DEC-08', 'note' => 'Percobaan kirim sebelum dead letter', 'min' => 1, 'max' => 10, 'critical' => false],
            'ntf.retry.backoff_minutes' => ['value' => [1, 5, 15], 'dec' => 'DEC-08', 'note' => 'Jeda (menit) sebelum percobaan ulang ke-1, ke-2, dst.', 'min' => 1, 'max' => 1440, 'critical' => false],
            // TODO-DEC-08: audit (retensi, volume, ekspor)
            'aud.view_window_days' => ['value' => 365, 'dec' => 'DEC-08', 'note' => 'Rentang waktu entri audit yang dapat dibaca (0 = tanpa batas)', 'min' => 0, 'max' => 3650, 'critical' => true],
            'aud.export_max_rows' => ['value' => 5000, 'dec' => 'DEC-08', 'note' => 'Batas baris per ekspor audit', 'min' => 1, 'max' => 100000, 'critical' => true],
            'aud.retention_months' => ['value' => null, 'dec' => 'DEC-08', 'note' => 'Retensi audit belum diputuskan: null = disimpan tanpa batas; tidak ada job penghapusan', 'min' => 1, 'max' => 1200, 'type' => 'int_nullable', 'critical' => true],
            // TODO-DEC-08: persetujuan hak kritis
            'rbac.critical_grant_requires_approval' => ['value' => true, 'dec' => 'DEC-08', 'note' => 'Penugasan role dengan permission kritis butuh persetujuan orang kedua', 'critical' => true],
        ];
    }

    /** @var array<string, array<string, mixed>> definisi yang didaftarkan modul lain */
    private array $registered = [];

    /**
     * Modul mendaftarkan parameternya sendiri (mis. DOC: `doc.*`) dengan bentuk sama seperti defaults().
     * Nilai null butuh `type` eksplisit; kunci ganda ditolak.
     *
     * @param  array<string, array<string, mixed>>  $definitions
     */
    public function register(array $definitions): void
    {
        foreach ($definitions as $key => $definition) {
            if (array_key_exists($key, $this->baseDefaults()) || array_key_exists($key, $this->registered)) {
                throw new InvalidArgumentException("Parameter sudah terdaftar: {$key}");
            }

            if ($definition['value'] === null && ! isset($definition['type'])) {
                throw new InvalidArgumentException("Parameter bernilai null butuh tipe eksplisit: {$key}");
            }

            $this->registered[$key] = $definition;
        }
    }

    /** @return array<string, array<string, mixed>> mentah (bawaan + terdaftar) */
    public function defaults(): array
    {
        return $this->baseDefaults() + $this->registered;
    }

    /**
     * Definisi ternormalisasi: key, default, dec, note, type, min, max, allowed, critical, group.
     *
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        $out = [];

        foreach ($this->defaults() as $key => $d) {
            $out[$key] = [
                'key' => $key, 'default' => $d['value'], 'dec' => $d['dec'] ?? null, 'note' => $d['note'] ?? '',
                'type' => $d['type'] ?? $this->inferType($d['value']), 'min' => $d['min'] ?? null, 'max' => $d['max'] ?? null,
                'allowed' => $d['allowed'] ?? null, 'critical' => (bool) ($d['critical'] ?? false), 'group' => strtok($key, '.'),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function definition(string $key): array
    {
        return $this->definitions()[$key] ?? throw new InvalidArgumentException("Parameter tidak dikenal: {$key}");
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->defaults());
    }

    /**
     * Nilai pada tanggal itu: versi APPROVED yang efektif (tanggal efektif terbaru, lalu versi tertinggi),
     * jika tidak ada maka nilai bawaan aman. Draf dan validated tidak pernah terbaca.
     */
    public function get(string $key, ?CarbonInterface $on = null): mixed
    {
        $definition = $this->definition($key);

        return $this->versionOn($key, $on)?->value ?? $definition['default'];
    }

    /** Baris versi yang berlaku pada tanggal itu (null = nilai bawaan). Simpan id/versinya pada transaksi yang memakainya. */
    public function versionOn(string $key, ?CarbonInterface $on = null): ?SystemParameter
    {
        $this->definition($key);
        $day = ($on ?? BusinessDate::now())->toDateString();

        return SystemParameter::query()->where('key', $key)->where('status', 'approved')->whereDate('effective_from', '<=', $day)
            ->orderByDesc('effective_from')->orderByDesc('version')->get()
            ->first(fn (SystemParameter $row) => $row->effective_to === null || $row->effective_to->toDateString() >= $day);
    }

    private function inferType(mixed $value): string
    {
        return match (true) {
            is_bool($value) => 'bool', is_int($value) => 'int', is_array($value) => 'int_list', default => 'string',
        };
    }
}
