<?php

namespace App\Modules\Audit\Http\Middleware;

use App\Support\Audit\CorrelationId;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class AssignCorrelationId
{
    public function __construct(private readonly CorrelationId $correlation) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->correlation->reset();
        Log::shareContext(['correlation_id' => $this->correlation->get()]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $this->correlation->get());

        return $response;
    }
}
