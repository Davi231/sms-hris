<?php

namespace App\Http\Middleware;

use App\Support\Locale\LocaleResolver;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function __construct(private readonly LocaleResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolver->resolve($request);

        App::setLocale($locale);
        // Format tanggal dan angka mengikuti locale. Tanggal kerja dan zona
        // waktu site tidak terpengaruh (aturan waktu).
        Carbon::setLocale($locale);
        Number::useLocale($locale);

        return $next($request);
    }
}
