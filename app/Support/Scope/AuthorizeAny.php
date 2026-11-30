<?php

namespace App\Support\Scope;

use App\Support\Audit\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `can.any:PERM1,PERM2`: lolos bila pengguna memegang SALAH SATU permission (evaluator yang sama,
 * default deny). Pemeriksaan tanpa audit per percobaan; penolakan dicatat sekali di security log.
 */
class AuthorizeAny
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        foreach ($permissions as $permission) {
            if (Access::allows($permission)) {
                return $next($request);
            }
        }

        $this->audit->record('access.denied', actor: $request->user(), result: 'denied', metadata: ['permission' => implode('|', $permissions), 'reason' => 'no_permission']);

        abort(403);
    }
}
