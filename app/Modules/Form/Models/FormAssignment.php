<?php

namespace App\Modules\Form\Models;

use App\Modules\Employee\Models\Employee;
use App\Modules\Form\FormAccess;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Models\ServiceType;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FRM-003 penugasan template ke satu sasaran dalam satu periode. Tidak dihapus: diakhiri atau dibatalkan. */
class FormAssignment extends Model implements ScopedResource
{
    public const TARGETS = ['service', 'project', 'employee'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['template_id' => 'integer', 'service_type_id' => 'integer', 'project_id' => 'integer', 'employee_id' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'ended_at' => 'datetime'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class, 'template_id');
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function scopeAttributes(): array
    {
        return app(FormAccess::class)->assignment($this)->scopeAttributes();
    }
}
