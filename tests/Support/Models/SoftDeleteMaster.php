<?php

namespace Tests\Support\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Master uji yang benar: SoftDeletes. */
class SoftDeleteMaster extends Model
{
    use SoftDeletes;
}
