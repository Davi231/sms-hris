<?php

namespace Tests\Support;

use App\Support\Concurrency\RecordVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Field `version` seperti yang dibawa formulir ubah saat ini juga (UX-14). Sidik dari halaman diuji di tests/Feature/StaleEditTest.php. */
final class Version
{
    public static function of(Model|Collection $current): string
    {
        return RecordVersion::of($current instanceof Model ? $current->fresh() : $current);
    }
}
