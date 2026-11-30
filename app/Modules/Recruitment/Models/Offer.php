<?php

namespace App\Modules\Recruitment\Models;

use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ATS-004: penawaran kerja; berlaku setelah disetujui orang lain. */
class Offer extends Model implements Approvable, ScopedResource
{
    /** Penawaran yang masih berjalan: hanya satu sekaligus. */
    public const OPEN = ['draft', 'in_review', 'returned', 'offered', 'accepted'];

    protected $table = 'ats_offers';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['candidacy_id' => 'integer', 'created_by' => 'integer', 'last_edited_by' => 'integer', 'start_date' => 'date', 'expires_on' => 'date', 'responded_at' => 'datetime'];
    }

    public function candidacy(): BelongsTo
    {
        return $this->belongsTo(Candidacy::class);
    }

    public function expired(): bool
    {
        return $this->getAttribute('status') === 'offered' && $this->expires_on->toDateString() < BusinessDate::today();
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        return $this->getAttribute('status');
    }

    public function scopeAttributes(): array
    {
        return $this->candidacy->vacancy->scopeAttributes();
    }
}
