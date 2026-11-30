<?php

namespace App\Modules\Performance\Models;

use App\Support\Concerns\Lockable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** PER-004: satu revisi penilaian. Revisi baru tidak menimpa yang lama; yang dikembalikan, terbit, atau digantikan terkunci. */
class ReviewVersion extends Model
{
    use Lockable;

    protected $table = 'per_review_versions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['review_id' => 'integer', 'revision' => 'integer', 'kpi_result_id' => 'integer', 'kpi_revision' => 'integer', 'kpi_total' => 'float', 'kpi_lines' => 'array', 'manual_score' => 'float',
            'contributors' => 'array', 'evidence_by' => 'integer', 'submitted_at' => 'datetime', 'reviewed_by' => 'integer', 'reviewed_at' => 'datetime', 'decided_at' => 'datetime',
            'published_at' => 'datetime', 'locked_at' => 'datetime'];
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(PerformanceReview::class, 'review_id');
    }

    public function privateNotes(): HasMany
    {
        return $this->hasMany(PrivateNote::class, 'version_id')->orderBy('id');
    }

    /** @return list<int> daftar penyusun ditambah pelaku ini */
    public function withContributor(int $userId): array
    {
        return array_values(array_unique([...($this->contributors ?? []), $userId]));
    }
}
