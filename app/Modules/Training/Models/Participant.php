<?php

namespace App\Modules\Training\Models;

use App\Modules\Employee\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Participant extends Model
{
    public const STATUSES = ['assigned', 'in_progress', 'completed', 'failed'];

    protected $table = 'trn_participants';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['session_id' => 'integer', 'employee_id' => 'integer', 'completed_on' => 'date'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
