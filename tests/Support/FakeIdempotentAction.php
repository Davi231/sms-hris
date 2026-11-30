<?php

namespace Tests\Support;

use App\Support\Concerns\Idempotent;
use Closure;

/** Aksi uji yang memakai trait Idempotent. */
final class FakeIdempotentAction
{
    use Idempotent;

    public function handle(string $key, Closure $effect): bool
    {
        return $this->once($key, $effect);
    }
}
