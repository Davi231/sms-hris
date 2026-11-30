<?php

namespace App\Modules\Career\Models;

use Illuminate\Database\Eloquent\Model;

/** CAR-002: profil pelamar. */
class ApplicantProfile extends Model
{
    protected $table = 'car_profiles';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'consent_version' => 'integer', 'consented_at' => 'datetime'];
    }
}
