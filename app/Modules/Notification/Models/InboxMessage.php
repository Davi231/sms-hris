<?php

namespace App\Modules\Notification\Models;

use App\Models\User;
use App\Modules\Notification\NotificationEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Lang;

/** Pesan inbox. Hanya read_at yang boleh berubah; tidak ada hapus. */
class InboxMessage extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['params' => 'array', 'link_params' => 'array', 'read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class, 'message_id');
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * Judul dan isi dalam bahasa penerima (atau $locale). Isi hanya memuat parameter yang lolos ContentGuard.
     *
     * @return array{title: string, body: string, icon: string}
     */
    public function render(?string $locale = null): array
    {
        $locale ??= $this->recipient?->preferredLocale() ?? config('app.locale');
        $params = $this->params ?? [];

        if (isset($params['type'])) {
            $params['type'] = $this->typeLabel($params['type'], $locale);
        }

        return [
            'title' => __("ntf::ntf.events.{$this->event_key}.title", $params, $locale),
            'body' => __("ntf::ntf.events.{$this->event_key}.body", $params, $locale),
            'icon' => NotificationEvents::definition($this->event_key)['icon'] ?? 'bell',
        ];
    }

    private function typeLabel(string $key, string $locale): string
    {
        $lookup = "apr::apr.types.{$key}";

        return Lang::has($lookup, $locale) ? __($lookup, [], $locale) : $key;
    }
}
