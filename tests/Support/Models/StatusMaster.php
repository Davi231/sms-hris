<?php

namespace Tests\Support\Models;

use Illuminate\Database\Eloquent\Model;

/** Master uji yang benar: dinonaktifkan lewat kolom status. */
class StatusMaster extends Model
{
    public const DEACTIVATION_COLUMN = 'is_active';
}
