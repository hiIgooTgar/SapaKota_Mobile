<?php

namespace App\Http\Controllers\API\Main;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class WilayahController extends Controller
{
    private const BASE_URL = 'https://wilayah.id/api';
    private const CACHE_TTL_SECONDS = 86400;

    public function provinces(): JsonResponse
    {
        return $this->proxyWilayah('provinces', '/provinces.json');
    }

    public function regencies(string $provinceCode): JsonResponse
    {
        $code = trim($provinceCode);
        if ($code === '') {
            return $this->errorResponse('INVALID_CODE', 'Kode provinsi diperlukan.', Response::HTTP_BAD_REQUEST);
        }

        return $this->proxyWilayah("regencies:{$code}", "/regencies/{$code}.json");
    }

    public function districts(string $regencyCode): JsonResponse
    {
        $code = trim($regencyCode);
        if ($code === '') {
            return $this->errorResponse('INVALID_CODE', 'Kode kabupaten/kota diperlukan.', Response::HTTP_BAD_REQUEST);
        }

        return $this->proxyWilayah("districts:{$code}", "/districts/{$code}.json");
    }

    public function villages(string $districtCode): JsonResponse
    {
        $code = trim($districtCode);
        if ($code === '') {
            return $this->errorResponse('INVALID_CODE', 'Kode kecamatan diperlukan.', Response::HTTP_BAD_REQUEST);
        }

        return $this->proxyWilayah("villages:{$code}", "/villages/{$code}.json");
    }

    public function resolve(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'province_code' => ['required', 'string', 'max:30'],
                'regency_code'  => ['required', 'string', 'max:30'],
                'district_code' => ['required', 'string', 'max:30'],
                'village_code'  => ['required', 'string', 'max:30'],
            ]);

            $prov = $this->findItem($this->fetchList('provinces', '/provinces.json'), $validated['province_code']);
            if (! $prov) {
                return $this->errorResponse('PROVINCE_NOT_FOUND', 'Provinsi tidak ditemukan.', Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $reg = $this->findItem(
                $this->fetchList("regencies:{$prov['code']}", "/regencies/{$prov['code']}.json"),
                $validated['regency_code']
            );
            if (! $reg) {
                return $this->errorResponse('REGENCY_MISMATCH', 'Kabupaten/kota tidak sesuai dengan provinsi.', Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $dist = $this->findItem(
                $this->fetchList("districts:{$reg['code']}", "/districts/{$reg['code']}.json"),
                $validated['district_code']
            );
            if (! $dist) {
                return $this->errorResponse('DISTRICT_MISMATCH', 'Kecamatan tidak sesuai dengan kabupaten/kota.', Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $vill = $this->findItem(
                $this->fetchList("villages:{$dist['code']}", "/villages/{$dist['code']}.json"),
                $validated['village_code']
            );
            if (! $vill) {
                return $this->errorResponse('VILLAGE_MISMATCH', 'Kelurahan/desa tidak sesuai dengan kecamatan.', Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return response()->json([
                'success' => true,
                'message' => 'Relasi wilayah valid.',
                'data' => [
                    'codes' => [
                        'province_code' => (string) $prov['code'],
                        'regency_code'  => (string) $reg['code'],
                        'district_code' => (string) $dist['code'],
                        'village_code'  => (string) $vill['code'],
                    ],
                    'users_payload' => [
                        'provinsi'  => (string) $prov['name'],
                        'kabupaten' => (string) $reg['name'],
                        'kecamatan' => (string) $dist['name'],
                        'kelurahan' => (string) $vill['name'],
                    ],
                ],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success'    => false,
                'error_code' => 'VALIDATION_FAILED',
                'message'    => 'Validasi kode wilayah gagal.',
                'errors'     => $e->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            Log::error('Wilayah resolve error', ['error' => $e->getMessage()]);
            return $this->errorResponse('WILAYAH_UPSTREAM_ERROR', 'Gagal memverifikasi relasi wilayah.', Response::HTTP_BAD_GATEWAY);
        }
    }

    private function proxyWilayah(string $cacheKey, string $path): JsonResponse
    {
        try {
            $payload = Cache::remember("wilayah:{$cacheKey}", self::CACHE_TTL_SECONDS, function () use ($path) {
                $response = Http::withHeaders([
                    'User-Agent' => 'SapaKota-Laravel/1.0',
                    'Accept'     => 'application/json',
                ])
                    ->timeout(10)
                    ->get(self::BASE_URL . $path);

                return [
                    'status' => $response->status(),
                    'body'   => $response->json(),
                ];
            });

            $status = (int) ($payload['status'] ?? 502);
            if ($status >= 400 || ! is_array($payload['body'])) {
                Cache::forget("wilayah:{$cacheKey}");
                return $this->errorResponse(
                    'WILAYAH_UPSTREAM_ERROR',
                    'Gagal memuat data wilayah dari sumber eksternal.',
                    $status >= 400 ? $status : Response::HTTP_BAD_GATEWAY
                );
            }

            return response()->json([
                'success' => true,
                'data'    => $payload['body']['data'] ?? $payload['body'],
            ]);
        } catch (ConnectionException $e) {
            Log::warning('Wilayah API timeout', ['path' => $path, 'error' => $e->getMessage()]);
            return $this->errorResponse('WILAYAH_TIMEOUT', 'Koneksi ke API Wilayah melebihi batas waktu.', Response::HTTP_GATEWAY_TIMEOUT);
        } catch (\Throwable $e) {
            Log::error('Wilayah API error', ['path' => $path, 'error' => $e->getMessage()]);
            return $this->errorResponse('WILAYAH_ERROR', 'Terjadi kesalahan saat mengambil data wilayah.', Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function fetchList(string $cacheKey, string $path): array
    {
        $payload = Cache::remember("wilayah:{$cacheKey}", self::CACHE_TTL_SECONDS, function () use ($path) {
            $response = Http::withHeaders([
                'User-Agent' => 'SapaKota-Laravel/1.0',
                'Accept'     => 'application/json',
            ])
                ->timeout(10)
                ->get(self::BASE_URL . $path);

            if ($response->failed()) {
                return null;
            }

            return [
                'status' => $response->status(),
                'body'   => $response->json(),
            ];
        });

        if (! is_array($payload) || ! is_array($payload['body'] ?? null)) {
            return [];
        }

        $list = $payload['body']['data'] ?? $payload['body'];
        return is_array($list) ? $list : [];
    }

    private function findItem(array $list, string $code): ?array
    {
        foreach ($list as $item) {
            if (is_array($item) && (string) ($item['code'] ?? '') === $code) {
                return $item;
            }
        }

        return null;
    }

    private function errorResponse(string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'success'    => false,
            'error_code' => $code,
            'message'    => $message,
        ], $status);
    }
}