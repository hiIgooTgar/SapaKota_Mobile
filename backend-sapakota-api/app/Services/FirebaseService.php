<?php

namespace App\Services;

use Kreait\Firebase\Contract\Auth as FirebaseAuth;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;

/**
 * Pintu komunikasi Laravel ke Firebase.
 *
 * - Bagian AUTH  : Andhika (verifikasi ID token login).
 * - Bagian RTDB & FCM : Satria (ditambahkan di file ini).
 */
class FirebaseService
{
    public function __construct(
        private readonly FirebaseAuth $auth,
    ) {}

    /* ======================== AUTH ======================== */

    /**
     * Memverifikasi ID token yang dikirim aplikasi Flutter setelah login Firebase.
     *
     * @return array{uid: string, email: ?string, email_verified: bool, name: ?string}|null
     *         null jika token palsu, rusak, atau sudah kedaluwarsa.
     */
    public function verifyIdToken(string $idToken): ?array
    {
        try {
            $token = $this->auth->verifyIdToken($idToken);
        } catch (FailedToVerifyToken) {
            return null;
        }

        $claims = $token->claims();

        return [
            'uid'            => $claims->get('sub'),
            'email'          => $claims->get('email'),
            'email_verified' => (bool) $claims->get('email_verified', false),
            'name'           => $claims->get('name'),
        ];
    }

    /* ===================== RTDB & FCM ===================== */
    // Method Realtime Database dan Cloud Messaging ditambahkan Satria di sini.
}