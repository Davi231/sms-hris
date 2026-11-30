<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Support\Scope\AccessEvaluator;
use App\Support\Scope\MfaContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mengarahkan pengguna yang sudah login tetapi wajib MFA dan belum terverifikasi ke tantangan/pendaftaran MFA. */
class EnsureMfa
{
    public function __construct(private readonly AccessEvaluator $evaluator, private readonly MfaContext $mfa) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $this->evaluator->requiresMfa($user) && ! $this->mfa->verified($user)) {
            return redirect()->route($user->hasConfirmedMfa() ? 'mfa.challenge' : 'mfa.setup');
        }

        return $next($request);
    }
}
