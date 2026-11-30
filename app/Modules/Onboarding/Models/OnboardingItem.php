<?php

namespace App\Modules\Onboarding\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnboardingItem extends Model
{
    protected $table = 'onb_items';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['case_id' => 'integer', 'required' => 'boolean', 'due_date' => 'date', 'done_at' => 'datetime'];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(OnboardingCase::class, 'case_id');
    }
}
