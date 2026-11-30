<?php

namespace App\Modules\Form\Enums;

/** FRM-001: jenis field yang didukung. */
enum FieldType: string
{
    case Text = 'text';
    case Number = 'number';
    case Choice = 'choice';
    case Checklist = 'checklist';
    case Date = 'date';
    case Photo = 'photo';

    public function label(): string
    {
        return __('frm::frm.type.'.$this->value);
    }
}
