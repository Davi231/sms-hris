<?php

namespace App\Modules\Approval\Models;

use App\Models\User;
use App\Support\Concerns\HasEffectiveDating;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalDelegation extends Model
{
    use HasEffectiveDating;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['transaction_types' => 'array', 'effective_from' => 'date', 'effective_to' => 'date', 'revoked_at' => 'datetime'];
    }

    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_id');
    }

    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }
}
