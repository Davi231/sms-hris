<?php

namespace App\Modules\Assessment\Models;

use App\Models\User;
use App\Modules\Career\Models\Application;
use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ASM-002: penilaian satu kandidat oleh satu penilai. Hanya penilai yang ditugaskan dan peninjau yang membacanya (BR-ASM). */
class Assessment extends Model implements Approvable, ScopedResource
{
    public const EDITABLE = ['assigned', 'in_progress', 'returned'];

    protected $table = 'asm_assessments';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['application_id' => 'integer', 'template_id' => 'integer', 'template_version' => 'integer', 'evaluator_id' => 'integer', 'created_by' => 'integer', 'last_edited_by' => 'integer',
            'scores' => 'array', 'total' => 'float', 'decided_at' => 'datetime'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(AssessmentTemplate::class, 'template_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id')->withTrashed();
    }

    public function creatorId(): int
    {
        return (int) ($this->last_edited_by ?? $this->created_by);
    }

    public function status(): string
    {
        $status = $this->getAttribute('status');

        return ['assigned' => 'draft', 'in_progress' => 'draft', 'submitted' => 'in_review'][$status] ?? $status;
    }

    public function scopeAttributes(): array
    {
        return $this->application->vacancy->scopeAttributes();
    }
}
