<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'error_code' => 'UNAUTHENTICATED',
                'message' => 'Autentikasi diperlukan. Silakan masuk terlebih dahulu.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if ($user->status !== 'aktif') {
            return response()->json([
                'success' => false,
                'error_code' => 'ACCOUNT_INACTIVE',
                'message' => 'Akses ditolak. Akun pengguna sedang berstatus nonaktif.',
            ], Response::HTTP_FORBIDDEN);
        }

        $allowedRoles = [];
        foreach ($roles as $role) {
            foreach (explode(',', $role) as $item) {
                $trimmed = trim($item);
                if ($trimmed !== '') {
                    $allowedRoles[] = $trimmed;
                }
            }
        }

        if (! in_array($user->role, $allowedRoles, true)) {
            return response()->json([
                'success' => false,
                'error_code' => 'ROLE_FORBIDDEN',
                'message' => 'Akses ditolak untuk peran pengguna ini.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}