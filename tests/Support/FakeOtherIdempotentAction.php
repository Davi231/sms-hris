<?php

namespace Tests\Support;

use App\Support\Concerns\Idempotent;
use Closure;

/** Aksi kedua: kunci yang sama pada aksi berbeda tidak saling memblokir. */
final class FakeOtherIdempotentAction
{
    use Idempotent;

    public function handle(string $key, Closure $effect): bool
    {
        return $this->once($key, $effect);
    }
}
