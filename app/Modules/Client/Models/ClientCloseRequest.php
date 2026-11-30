<?php

namespace App\Modules\Client\Models;

use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Permintaan penutupan paksa klien yang masih punya proyek aktif (override resmi). Approvable; pembuat = pengubah terakhir. */
class ClientCloseRequest extends Model implements Approvable, ScopedResource
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['projects_snapshot' => 'array', 'approved_at' => 'datetime'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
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
        return $this->client->scopeAttributes();
    }
}
