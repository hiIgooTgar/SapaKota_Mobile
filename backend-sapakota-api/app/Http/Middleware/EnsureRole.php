<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Hanya meneruskan request jika peran user termasuk dalam $roles.
     *
     * Pemakaian di route: ->middleware('role:petugas') atau 'role:petugas,admin'
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Tidak terautentikasi.',
            ], 401);
        }

        if (! $user->hasRole(...$roles)) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses ke fitur ini.',
            ], 403);
        }

        return $next($request);
    }
}