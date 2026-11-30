<?php

namespace App\Modules\Onboarding\Models;

use Illuminate\Database\Eloquent\Model;

class Requirement extends Model
{
    public const KINDS = ['manual', 'contract_signed', 'account_linked', 'employee_validated'];

    protected $table = 'onb_requirements';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['service_type_id' => 'integer', 'required' => 'boolean', 'is_active' => 'boolean', 'position' => 'integer'];
    }
}
