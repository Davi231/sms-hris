<?php

namespace App\Modules\Performance\Models;

use Illuminate\Database\Eloquent\Model;

/** Catatan privat satu reviewer pada satu revisi (PER-002): hanya penulisnya dan penyetuju. */
class PrivateNote extends Model
{
    protected $table = 'per_private_notes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['version_id' => 'integer', 'author_id' => 'integer'];
    }
}
