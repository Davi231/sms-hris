<?php

namespace App\Support\Ui;

/**
 * Status umum untuk <x-ui.status-chip>. Label lewat terjemahan; warna selalu
 * dipasangkan dengan ikon dan teks (tidak hanya warna).
 */
enum StatusTone: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case New = 'new';
    case Rejected = 'rejected';

    public function label(): string
    {
        return __('common.status.'.$this->value);
    }

    /** Nama ikon Heroicons (outline). */
    public function icon(): string
    {
        return match ($this) {
            self::Pending => 'clock',
            self::Approved => 'check-circle',
            self::New => 'sparkles',
            self::Rejected => 'x-circle',
        };
    }
}
