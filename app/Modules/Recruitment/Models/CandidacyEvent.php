<?php

namespace App\Modules\Recruitment\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat perpindahan dan keputusan (append-only). */
class CandidacyEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ats_events';

    protected $guarded = [];
}
