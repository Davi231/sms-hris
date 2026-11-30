<?php

namespace App\Modules\Shift\Models;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Project\Models\Project;
use App\Modules\Site\Models\Site;
use App\Support\Concerns\RecordLockedException;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jadwal satu karyawan pada satu tanggal kerja (tanggal lokal site saat shift dimulai), berversi. Versi terbit dan yang digantikan tidak dapat
 * diubah: koreksi selalu versi baru, jadi absensi yang menyimpan ID-nya tetap membaca jam lama (UAT-SHF). Tidak pernah dihapus.
 */
class ShiftEntry extends Model implements ScopedResource
{
    public const KINDS = ['shift', 'off', 'none'];

    /** Belum terbit: masih dapat diubah (draft) atau menunggu persetujuan (in_review). */
    public const OPEN = ['draft', 'in_review'];

    /** Peringkat sumber (BR-SHF, TODO-DEC-02): individu mengalahkan massal, massal mengalahkan pola. */
    public const RANK = ['individual' => 3, 'import' => 3, 'bulk' => 2, 'pattern' => 1];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['employee_id' => 'integer', 'assignment_id' => 'integer', 'project_id' => 'integer', 'site_id' => 'integer', 'template_version_id' => 'integer', 'break_minutes' => 'integer',
            'revision' => 'integer', 'publication_id' => 'integer', 'correction_id' => 'integer', 'work_date' => 'date', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
            'break_starts_at' => 'datetime', 'published_at' => 'datetime', 'superseded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $row) {
            $slot = $row->employee_id.':'.$row->work_date->toDateString();
            $row->open_key = in_array($row->state, self::OPEN, true) ? $slot : null;
            $row->live_key = $row->state === 'published' ? $slot : null;
        });

        static::updating(function (self $row) {
            $stored = $row->getRawOriginal('state');

            if (in_array($stored, self::OPEN, true)) {
                return;
            }

            // Satu-satunya perubahan pada versi yang sudah final: terbit -> digantikan.
            $allowed = ['state', 'live_key', 'superseded_at', 'updated_at'];

            if ($stored !== 'published' || $row->state !== 'superseded' || array_diff(array_keys($row->getDirty()), $allowed) !== []) {
                throw RecordLockedException::for($row);
            }
        });

        static::deleting(fn (self $row) => throw RecordLockedException::for($row));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(ShiftTemplateVersion::class, 'template_version_id');
    }

    public function crossesMidnight(): bool
    {
        return $this->starts_at !== null && $this->localEnd()->toDateString() !== $this->localStart()->toDateString();
    }

    public function localStart(): ?Carbon
    {
        return $this->starts_at?->copy()->setTimezone($this->timezone);
    }

    public function localEnd(): ?Carbon
    {
        return $this->ends_at?->copy()->setTimezone($this->timezone);
    }

    public function scopeAttributes(): array
    {
        $region = $this->site?->region_id;

        return ['project' => $this->project_id ? [$this->project_id] : [], 'site' => $this->site_id ? [$this->site_id] : [], 'region' => $region ? [$region] : []];
    }
}
