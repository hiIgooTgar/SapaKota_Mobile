<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FirebaseService
{
    private string $projectId;
    private string $databaseUrl;
    private ?array $credentials = null;
    private ?string $initError = null;

    public function __construct()
    {
        $this->projectId = trim((string) config('firebase.project_id', ''));
        $this->databaseUrl = rtrim(trim((string) config('firebase.database_url', '')), '/');

        $relPath = trim((string) config('firebase.credentials_path', 'storage/app/firebase/firebase-credentials.json'));
        if ($relPath === '') {
            $this->initError = 'Lokasi berkas kredensial Firebase belum diatur.';
            return;
        }

        $fullPath = str_starts_with($relPath, '/') || preg_match('/^[A-Za-z]:\\\\/', $relPath)
            ? $relPath
            : base_path($relPath);

        if (! is_file($fullPath)) {
            $this->initError = "Berkas kredensial Firebase tidak ditemukan pada jalur: {$fullPath}";
            return;
        }

        $decoded = json_decode((string) file_get_contents($fullPath), true);
        if (! is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            $this->initError = 'Format JSON akun layanan (service account) Firebase tidak sah.';
            return;
        }

        $this->credentials = $decoded;
    }

    public function isDatabaseConfigured(): bool
    {
        return $this->credentials !== null && $this->databaseUrl !== '';
    }

    public function isMessagingConfigured(): bool
    {
        return $this->credentials !== null && $this->projectId !== '';
    }

    public function syncReportProgress(int $idLaporan, array $payload): bool
    {
        if (! $this->isDatabaseConfigured()) {
            $this->logNotConfigured('sinkronisasi kemajuan laporan');
            return false;
        }

        try {
            $accessToken = $this->getAccessToken([
                'https://www.googleapis.com/auth/firebase.database',
                'https://www.googleapis.com/auth/userinfo.email',
            ]);

            $url = "{$this->databaseUrl}/reports/{$idLaporan}.json";

            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->put($url, array_merge($payload, [
                    'id_laporan' => $idLaporan,
                    'updated_at' => now()->toIso8601String(),
                ]));

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('Gagal menyinkronkan kemajuan laporan ke Firebase Realtime Database.', [
                'id_laporan' => $idLaporan,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function syncUserProfile(string $firebaseUid, array $userPayload): bool
    {
        if (! $this->isDatabaseConfigured() || trim($firebaseUid) === '') {
            $this->logNotConfigured('sinkronisasi profil pengguna');
            return false;
        }

        try {
            $accessToken = $this->getAccessToken([
                'https://www.googleapis.com/auth/firebase.database',
                'https://www.googleapis.com/auth/userinfo.email',
            ]);

            $encodedUid = rawurlencode($firebaseUid);
            $url = "{$this->databaseUrl}/users/{$encodedUid}.json";

            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->put($url, array_merge($userPayload, [
                    'firebase_uid' => $firebaseUid,
                    'updated_at' => now()->toIso8601String(),
                ]));

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('Gagal menyinkronkan profil pengguna ke Firebase Realtime Database.', [
                'firebase_uid' => $firebaseUid,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function sendPushNotification(string $fcmToken, string $title, string $body, array $data = []): bool
    {
        if (! $this->isMessagingConfigured() || trim($fcmToken) === '') {
            $this->logNotConfigured('pengiriman notifikasi dorong FCM');
            return false;
        }

        try {
            $accessToken = $this->getAccessToken([
                'https://www.googleapis.com/auth/firebase.messaging',
            ]);

            $stringData = [];
            foreach ($data as $key => $value) {
                $stringData[(string) $key] = is_scalar($value) ? (string) $value : (string) json_encode($value);
            }

            $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";

            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->post($url, [
                    'message' => [
                        'token' => $fcmToken,
                        'notification' => [
                            'title' => $title,
                            'body' => $body,
                        ],
                        'data' => $stringData,
                    ],
                ]);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirimkan notifikasi dorong FCM.', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function logNotConfigured(string $context): void
    {
        if ($this->initError !== null) {
            Log::info("Firebase dilewati pada {$context}: {$this->initError}");
        }
    }

    private function getAccessToken(array $scopes): string
    {
        if ($this->credentials === null) {
            throw new RuntimeException($this->initError ?? 'Kredensial Firebase belum tersedia.');
        }

        $cacheKey = 'firebase_access_token_' . md5(implode(' ', $scopes) . $this->credentials['client_email']);

        return Cache::remember($cacheKey, 3300, function () use ($scopes) {
            $now = time();
            $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->base64UrlEncode((string) json_encode([
                'iss' => $this->credentials['client_email'],
                'scope' => implode(' ', $scopes),
                'aud' => $this->credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signingInput = "{$header}.{$claims}";
            $privateKey = openssl_pkey_get_private($this->credentials['private_key']);
            if ($privateKey === false) {
                throw new RuntimeException('Kunci privat Firebase tidak dapat dibaca oleh OpenSSL.');
            }

            $signature = '';
            $signed = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
            if (! $signed) {
                throw new RuntimeException('Gagal menandatangani token JWT untuk autentikasi Firebase.');
            }

            $jwt = "{$signingInput}." . $this->base64UrlEncode($signature);

            $res = Http::asForm()
                ->timeout(10)
                ->post($this->credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

            if (! $res->failed() && ! empty($res->json('access_token'))) {
                return (string) $res->json('access_token');
            }

            throw new RuntimeException('Gagal memperoleh token akses Firebase: ' . $res->body());
        });
    }

    private function base64UrlEncode(string $input): string
    {
        return rtrim(strtr(base64_encode($input), '+/', '-_'), '=');
    }
}