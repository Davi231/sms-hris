<?php

namespace App\Modules\Rbac\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_critical' => 'boolean'];
    }
}
