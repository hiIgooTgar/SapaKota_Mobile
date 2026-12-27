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

        $fullPath = str_starts_with($relPath, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $relPath)
            ? $relPath
            : base_path($relPath);

        if (! is_file($fullPath) || ! is_readable($fullPath)) {
            $this->initError = "Berkas kredensial Firebase tidak ditemukan atau tidak dapat dibaca pada jalur: {$fullPath}";
            return;
        }

        $rawJson = file_get_contents($fullPath);
        $decoded = is_string($rawJson) ? json_decode($rawJson, true) : null;
        if (! is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            $this->initError = 'Format JSON akun layanan (service account) Firebase tidak sah.';
            return;
        }

        $this->credentials = $decoded;

        if ($this->projectId === '' && ! empty($decoded['project_id'])) {
            $this->projectId = trim((string) $decoded['project_id']);
        }
    }

    public function isDatabaseConfigured(): bool
    {
        return $this->credentials !== null && $this->databaseUrl !== '';
    }

    public function isMessagingConfigured(): bool
    {
        return $this->credentials !== null && $this->projectId !== '';
    }

    public function getInitError(): ?string
    {
        return $this->initError;
    }

    public function syncReportProgress(int $idLaporan, array $payload, bool $replace = false): bool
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
            $body = array_merge($payload, [
                'id_laporan' => $idLaporan,
                'updated_at' => now()->toIso8601String(),
            ]);

            $request = Http::withToken($accessToken)->timeout(10);
            $response = $replace ? $request->put($url, $body) : $request->patch($url, $body);

            if (! $response->successful()) {
                Log::warning('Respons gagal saat menyinkronkan kemajuan laporan ke Firebase.', [
                    'id_laporan' => $idLaporan,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Gagal menyinkronkan kemajuan laporan ke Firebase Realtime Database.', [
                'id_laporan' => $idLaporan,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function deleteReportProgress(int $idLaporan): bool
    {
        if (! $this->isDatabaseConfigured()) {
            $this->logNotConfigured('penghapusan data laporan');
            return false;
        }

        try {
            $accessToken = $this->getAccessToken([
                'https://www.googleapis.com/auth/firebase.database',
                'https://www.googleapis.com/auth/userinfo.email',
            ]);

            $url = "{$this->databaseUrl}/reports/{$idLaporan}.json";
            $response = Http::withToken($accessToken)->timeout(10)->delete($url);

            if (! $response->successful()) {
                Log::warning('Respons gagal saat menghapus node laporan di Firebase.', [
                    'id_laporan' => $idLaporan,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Gagal menghapus node laporan di Firebase Realtime Database.', [
                'id_laporan' => $idLaporan,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function syncAssignmentProgress(int $idPenugasan, array $payload): bool
    {
        if (! $this->isDatabaseConfigured()) {
            $this->logNotConfigured('sinkronisasi penugasan laporan');
            return false;
        }

        try {
            $accessToken = $this->getAccessToken([
                'https://www.googleapis.com/auth/firebase.database',
                'https://www.googleapis.com/auth/userinfo.email',
            ]);

            $url = "{$this->databaseUrl}/assignments/{$idPenugasan}.json";
            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->patch($url, array_merge($payload, [
                    'id_penugasan' => $idPenugasan,
                    'updated_at' => now()->toIso8601String(),
                ]));

            if (! $response->successful()) {
                Log::warning('Respons gagal saat menyinkronkan penugasan laporan ke Firebase.', [
                    'id_penugasan' => $idPenugasan,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Gagal menyinkronkan penugasan laporan ke Firebase Realtime Database.', [
                'id_penugasan' => $idPenugasan,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function syncUserProfile(string $firebaseUid, array $userPayload, bool $replace = false): bool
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
            $body = array_merge($userPayload, [
                'firebase_uid' => $firebaseUid,
                'updated_at' => now()->toIso8601String(),
            ]);

            $request = Http::withToken($accessToken)->timeout(10);
            $response = $replace ? $request->put($url, $body) : $request->patch($url, $body);

            if (! $response->successful()) {
                Log::warning('Respons gagal saat menyinkronkan profil pengguna ke Firebase.', [
                    'firebase_uid' => $firebaseUid,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return false;
            }

            return true;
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
        $token = trim($fcmToken);
        if (! $this->isMessagingConfigured() || $token === '') {
            $this->logNotConfigured('pengiriman notifikasi dorong FCM');
            return false;
        }

        try {
            $accessToken = $this->getAccessToken([
                'https://www.googleapis.com/auth/firebase.messaging',
            ]);

            $stringData = $this->normalizeFcmData($data);
            $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";

            $message = [
                'token' => $token,
                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],
                'android' => [
                    'priority' => 'high',
                ],
            ];

            if (! empty($stringData)) {
                $message['data'] = $stringData;
            }

            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->post($url, ['message' => $message]);

            if (! $response->successful()) {
                Log::warning('Respons gagal saat mengirimkan notifikasi dorong FCM.', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirimkan notifikasi dorong FCM.', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function sendMulticastNotification(array $fcmTokens, string $title, string $body, array $data = []): array
    {
        $result = ['sent' => 0, 'failed' => 0];
        $uniqueTokens = array_values(array_unique(array_filter(array_map('trim', $fcmTokens))));

        foreach ($uniqueTokens as $token) {
            if ($this->sendPushNotification($token, $title, $body, $data)) {
                $result['sent']++;
            } else {
                $result['failed']++;
            }
        }

        return $result;
    }

    private function normalizeFcmData(array $data): array
    {
        $normalized = [];

        foreach ($data as $key => $value) {
            if ($value === null) {
                $normalized[(string) $key] = '';
            } elseif (is_bool($value)) {
                $normalized[(string) $key] = $value ? 'true' : 'false';
            } elseif (is_scalar($value)) {
                $normalized[(string) $key] = (string) $value;
            } else {
                $encoded = json_encode($value);
                $normalized[(string) $key] = $encoded === false ? '' : $encoded;
            }
        }

        return $normalized;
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
            $tokenUri = $this->credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token';

            $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->base64UrlEncode((string) json_encode([
                'iss' => $this->credentials['client_email'],
                'scope' => implode(' ', $scopes),
                'aud' => $tokenUri,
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
                ->post($tokenUri, [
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
