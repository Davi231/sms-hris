<?php

namespace App\Modules\Recruitment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ATS-004: jadwal dan hasil wawancara. */
class Interview extends Model
{
    protected $table = 'ats_interviews';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['candidacy_id' => 'integer', 'scheduled_at' => 'datetime'];
    }

    public function candidacy(): BelongsTo
    {
        return $this->belongsTo(Candidacy::class);
    }
}
