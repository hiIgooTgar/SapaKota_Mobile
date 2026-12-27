<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class ApiExceptionHandler
{
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->shouldRenderJsonWhen(
            fn(Request $request, Throwable $e): bool => self::isApiRequest($request)
        );

        $exceptions->render(function (AuthenticationException $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error_code' => 'UNAUTHENTICATED',
                'message' => 'Autentikasi diperlukan. Silakan masuk terlebih dahulu untuk mengakses layanan ini.',
            ], Response::HTTP_UNAUTHORIZED);
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            $message = trim($e->getMessage());
            if ($message === '' || strtolower($message) === 'this action is unauthorized.') {
                $message = 'Akses ditolak. Anda tidak memiliki kewenangan untuk mengakses sumber daya ini.';
            }

            return response()->json([
                'success' => false,
                'error_code' => 'FORBIDDEN',
                'message' => $message,
            ], Response::HTTP_FORBIDDEN);
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error_code' => 'DATA_NOT_FOUND',
                'message' => 'Data yang diminta tidak ditemukan dalam basis data.',
            ], Response::HTTP_NOT_FOUND);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            if ($e->getPrevious() instanceof ModelNotFoundException) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'DATA_NOT_FOUND',
                    'message' => 'Data yang diminta tidak ditemukan dalam basis data.',
                ], Response::HTTP_NOT_FOUND);
            }

            return response()->json([
                'success' => false,
                'error_code' => 'URL_NOT_FOUND',
                'message' => 'Alamat tautan (URL) atau titik akhir API yang diminta tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error_code' => 'METHOD_NOT_ALLOWED',
                'message' => 'Metode permintaan HTTP tidak diperkenankan untuk alamat tautan ini.',
            ], Response::HTTP_METHOD_NOT_ALLOWED);
        });

        $exceptions->render(function (PostTooLargeException $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error_code' => 'PAYLOAD_TOO_LARGE',
                'message' => 'Ukuran berkas atau data yang dikirim melampaui batas maksimal peladen.',
            ], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        });

        $exceptions->render(function (ValidationException $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error_code' => 'VALIDATION_FAILED',
                'message' => 'Validasi data tidak terpenuhi. Mohon periksa kembali isian Anda.',
                'errors' => $e->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            $headers = $e->getHeaders();
            $retryAfter = $headers['Retry-After'] ?? null;

            return response()->json([
                'success' => false,
                'error_code' => 'TOO_MANY_REQUESTS',
                'message' => 'Batas frekuensi permintaan telah terlampaui. Silakan coba kembali beberapa saat lagi.',
                'retry_after_seconds' => $retryAfter !== null ? (int) $retryAfter : null,
            ], Response::HTTP_TOO_MANY_REQUESTS, $headers);
        });

        $exceptions->render(function (QueryException $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            $sqlState = $e->errorInfo[0] ?? null;
            $driverCode = $e->errorInfo[1] ?? null;

            if ($sqlState === '23000') {
                $message = $driverCode === 1062
                    ? 'Data duplikat terdeteksi dan melanggar ketentuan keunikan basis data.'
                    : 'Operasi tidak dapat diproses karena terdapat keterkaitan relasi pada basis data.';

                return response()->json([
                    'success' => false,
                    'error_code' => 'DATABASE_CONFLICT',
                    'message' => $message,
                ], Response::HTTP_CONFLICT);
            }

            $payload = [
                'success' => false,
                'error_code' => 'DATABASE_ERROR',
                'message' => 'Terjadi gangguan pada pemrosesan basis data. Silakan hubungi administrator.',
            ];

            if (config('app.debug')) {
                $payload['debug'] = [
                    'exception' => $e::class,
                    'sql_state' => $sqlState,
                    'detail' => $e->getMessage(),
                ];
            }

            return response()->json($payload, Response::HTTP_INTERNAL_SERVER_ERROR);
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            $status = $e->getStatusCode();
            $message = trim($e->getMessage());

            if ($message === '') {
                $message = match ($status) {
                    Response::HTTP_UNAUTHORIZED => 'Autentikasi diperlukan. Silakan masuk terlebih dahulu.',
                    Response::HTTP_FORBIDDEN => 'Akses ditolak. Anda tidak memiliki kewenangan untuk tindakan ini.',
                    Response::HTTP_NOT_FOUND => 'Sumber daya yang diminta tidak ditemukan.',
                    Response::HTTP_REQUEST_TIMEOUT => 'Waktu permintaan telah habis. Silakan coba kembali.',
                    Response::HTTP_REQUEST_ENTITY_TOO_LARGE => 'Ukuran permintaan atau berkas melampaui batas maksimal.',
                    Response::HTTP_UNSUPPORTED_MEDIA_TYPE => 'Format media permintaan tidak didukung.',
                    Response::HTTP_TOO_MANY_REQUESTS => 'Terlalu banyak permintaan. Silakan coba kembali beberapa saat lagi.',
                    Response::HTTP_SERVICE_UNAVAILABLE => 'Layanan sedang dalam pemeliharaan. Silakan coba kembali.',
                    default => 'Permintaan tidak dapat diproses oleh peladen.',
                };
            }

            return response()->json([
                'success' => false,
                'error_code' => 'HTTP_ERROR',
                'message' => $message,
            ], $status, $e->getHeaders());
        });

        $exceptions->render(function (Throwable $e, Request $request): ?JsonResponse {
            if (! self::isApiRequest($request)) {
                return null;
            }

            $payload = [
                'success' => false,
                'error_code' => 'INTERNAL_SERVER_ERROR',
                'message' => 'Terjadi kesalahan internal pada peladen. Silakan coba kembali beberapa saat lagi.',
            ];

            if (config('app.debug')) {
                $payload['debug'] = [
                    'exception' => $e::class,
                    'detail' => $e->getMessage(),
                ];
            }

            return response()->json($payload, Response::HTTP_INTERNAL_SERVER_ERROR);
        });
    }

    private static function isApiRequest(Request $request): bool
    {
        return $request->is('api') || $request->is('api/*') || $request->expectsJson();
    }
}
