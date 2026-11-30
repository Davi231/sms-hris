<?php

namespace App\Modules\Client\Models;

use App\Modules\Client\ClientIntegrations;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Master klien. Dinonaktifkan lewat status, tidak pernah dihapus. Scope (proyek/wilayah) diturunkan dari modul PRO/SITE lewat ClientIntegrations. */
class Client extends Model implements ScopedResource
{
    public const DEACTIVATION_COLUMN = 'status';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['activated_at' => 'datetime', 'deactivated_at' => 'datetime'];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class)->orderByDesc('is_primary')->orderBy('name');
    }

    public function history(): HasMany
    {
        return $this->hasMany(ClientStatusChange::class)->orderByDesc('id');
    }

    public function primaryContact(): ?ClientContact
    {
        return $this->contacts->first(fn (ClientContact $c) => $c->is_primary && $c->is_active);
    }

    public function scopeAttributes(): array
    {
        return app(ClientIntegrations::class)->scopeAttributes($this->id);
    }
}
