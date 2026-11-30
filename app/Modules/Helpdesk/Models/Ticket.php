<?php

namespace App\Modules\Helpdesk\Models;

use App\Models\User;
use App\Modules\Employee\Models\Employee;
use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tiket helpdesk. Antrean, unit, proyek, dan site disalin saat dibuat agar scope historis tidak berubah. */
class Ticket extends Model implements ScopedResource
{
    public const STATUSES = ['open', 'assigned', 'in_progress', 'waiting_employee', 'resolved', 'closed', 'reopened'];

    /** Status yang masih menunggu penyelesaian. */
    public const ACTIVE = ['open', 'assigned', 'in_progress', 'waiting_employee', 'reopened'];

    protected $table = 'hlp_tickets';

    protected $fillable = ['number', 'employee_id', 'category_id', 'queue', 'fallback', 'unit_id', 'project_id', 'site_id', 'subject', 'priority', 'status', 'assigned_to',
        'first_response_due_at', 'resolve_due_at', 'first_responded_at', 'resolved_at', 'closed_at', 'escalated_at', 'resolution'];

    protected function casts(): array
    {
        return ['fallback' => 'boolean', 'resolution' => 'encrypted', 'first_response_due_at' => 'datetime', 'resolve_due_at' => 'datetime',
            'first_responded_at' => 'datetime', 'resolved_at' => 'datetime', 'closed_at' => 'datetime', 'escalated_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'category_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderBy('id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /** Lewat tenggat penyelesaian, atau lewat tenggat respons pertama tanpa balasan petugas. Tanpa SLA = tidak pernah terlambat. */
    public function isOverdue(): bool
    {
        return $this->isActive() && (($this->resolve_due_at?->isPast() ?? false) || ($this->first_responded_at === null && ($this->first_response_due_at?->isPast() ?? false)));
    }

    /** @return array<string, mixed> */
    public static function attributesFor(?int $unit, ?int $project, ?int $site, int $category, ?int $ownerUserId): array
    {
        $region = $site ? Site::query()->whereKey($site)->value('region_id') : null;

        return ['unit' => $unit ? [$unit] : [], 'project' => $project ? [$project] : [], 'site' => $site ? [$site] : [], 'region' => $region ? [(int) $region] : [],
            'resource' => ['category' => $category]] + ($ownerUserId ? ['owner_user_id' => $ownerUserId] : []);
    }

    public function scopeAttributes(): array
    {
        return self::attributesFor($this->unit_id, $this->project_id, $this->site_id, (int) $this->category_id, $this->employee->user_id);
    }
}
