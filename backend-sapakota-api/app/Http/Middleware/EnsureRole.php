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

    private const VALID_ROLES = [
        'admin',
        'petugas',
        'warga',
    ];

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

        $status = strtolower(trim((string) ($user->status ?? '')));
        if ($status !== 'aktif') {
            return response()->json([
                'success' => false,
                'error_code' => 'ACCOUNT_INACTIVE',
                'message' => 'Akses ditolak. Akun pengguna sedang berstatus nonaktif.',
            ], Response::HTTP_FORBIDDEN);
        }

        $allowedRoles = [];
        foreach ($roles as $role) {
            foreach (explode(',', $role) as $item) {
                $normalized = strtolower(trim($item));
                if ($normalized !== '' && in_array($normalized, self::VALID_ROLES, true)) {
                    $allowedRoles[] = $normalized;
                }
            }
        }

        $allowedRoles = array_values(array_unique($allowedRoles));

        if (empty($allowedRoles)) {
            return response()->json([
                'success' => false,
                'error_code' => 'ROLE_FORBIDDEN',
                'message' => 'Konfigurasi peran pada endpoint ini tidak sah.',
            ], Response::HTTP_FORBIDDEN);
        }

        $userRole = strtolower(trim((string) ($user->role ?? '')));

        if (! in_array($userRole, self::VALID_ROLES, true) || ! in_array($userRole, $allowedRoles, true)) {
            return response()->json([
                'success' => false,
                'error_code' => 'ROLE_FORBIDDEN',
                'message' => 'Akses ditolak untuk peran pengguna ini.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
