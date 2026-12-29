<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\FirebaseService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    private const OTP_TTL_MINUTES = 10;
    private const OTP_RESEND_COOLDOWN_SECONDS = 120;
    private const RESET_VERIFIED_TTL_MINUTES = 15;
    private const OTP_MAX_ATTEMPTS = 5;

    public function register(Request $request): JsonResponse
    {
        try {
            $normalized = [
                'nama_lengkap' => $this->trimNullable($request->input('nama_lengkap')),
                'email' => $this->normalizeEmail($request->input('email')),
                'password' => $request->input('password'),
                'password_confirmation' => $request->input('password_confirmation'),
                'firebase_uid' => $this->trimNullable($request->input('firebase_uid')),
                'fcm_token' => $this->trimNullable($request->input('fcm_token')),
            ];

            $validated = validator($normalized, [
                'nama_lengkap' => ['required', 'string', 'min:2', 'max:100'],
                'email' => ['required', 'string', 'email', 'max:100', Rule::unique('users', 'email')],
                'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
                'firebase_uid' => ['nullable', 'string', 'max:128', Rule::unique('users', 'firebase_uid')],
                'fcm_token' => ['nullable', 'string', 'max:255'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $firebaseUid = $validated['firebase_uid'] ?? $this->generateUniqueFirebaseUid();
            $fcmToken = $validated['fcm_token'] ?? $this->generatePrefixedRandomToken('fcm_', 64);

            $user = DB::transaction(function () use ($validated, $firebaseUid, $fcmToken) {
                return User::create([
                    'nama_lengkap' => $validated['nama_lengkap'],
                    'email' => $validated['email'],
                    'password' => $validated['password'],
                    'firebase_uid' => $firebaseUid,
                    'fcm_token' => $fcmToken,
                    'role' => 'warga',
                    'status' => 'aktif',
                    'is_verified' => 0,
                    'email_verified_at' => null,
                ]);
            });

            $this->syncUserToFirebaseRealtimeDb($user);

            $otpResult = $this->issueAndSendOtp(
                $user->email,
                $user->nama_lengkap,
                'register',
                'Verifikasi OTP Pendaftaran - SapaKota'
            );

            $payload = [
                'email' => $user->email,
                'otp_required' => true,
                'otp_expires_in_minutes' => self::OTP_TTL_MINUTES,
                'otp_delivery_failed' => ! $otpResult['sent'],
                'user' => $this->formatUser($user),
            ];

            if (! $otpResult['sent'] && config('app.debug')) {
                $payload['debug_otp'] = $otpResult['otp'];
            }

            return response()->json([
                'success' => true,
                'message' => $otpResult['sent']
                    ? 'Pendaftaran berhasil. Kode OTP 5 digit telah dikirim ke email Anda.'
                    : 'Pendaftaran berhasil, namun pengiriman email OTP gagal. Gunakan fitur kirim ulang OTP.',
                'data' => $payload,
            ], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (QueryException $e) {
            return $this->handleQueryException($e, 'Gagal melaksanakan pendaftaran akun pada basis data.');
        }
    }

    public function verifyRegisterOtp(Request $request): JsonResponse
    {
        try {
            $validated = validator([
                'email' => $this->normalizeEmail($request->input('email')),
                'otp' => $this->trimNullable($request->input('otp')),
            ], [
                'email' => ['required', 'string', 'email', 'max:100'],
                'otp' => ['required', 'digits:5'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $user = User::query()->where('email', $validated['email'])->first();
            if (! $user) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'DATA_NOT_FOUND',
                    'message' => 'Akun dengan email tersebut tidak ditemukan.',
                ], Response::HTTP_NOT_FOUND);
            }

            $check = $this->verifyOtpRecord($validated['email'], 'register', $validated['otp'], false);
            if (! $check['valid']) {
                return response()->json([
                    'success' => false,
                    'error_code' => $check['code'],
                    'message' => $check['message'],
                ], $check['status']);
            }

            DB::transaction(function () use ($user, $validated) {
                $user->forceFill([
                    'is_verified' => 1,
                    'email_verified_at' => now(),
                ])->save();

                DB::table('email_otps')
                    ->where('email', $validated['email'])
                    ->where('purpose', 'register')
                    ->delete();
            });

            $token = $user->createToken('sapakota-mobile')->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'Verifikasi OTP berhasil. Akun Anda telah aktif dan terverifikasi.',
                'data' => [
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'user' => $this->formatUser($user->fresh()),
                ],
            ], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        }
    }

    public function resendOtp(Request $request): JsonResponse
    {
        try {
            $validated = validator([
                'email' => $this->normalizeEmail($request->input('email')),
                'purpose' => $this->trimNullable($request->input('purpose')) ?? 'register',
            ], [
                'email' => ['required', 'string', 'email', 'max:100'],
                'purpose' => ['required', Rule::in(['register', 'reset_password'])],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $user = User::query()->where('email', $validated['email'])->first();
            if (! $user || ! $user->isAktif()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Jika email terdaftar dan aktif, kode OTP baru telah dikirimkan.',
                ], Response::HTTP_OK);
            }

            if ($validated['purpose'] === 'register' && $user->isEmailVerified()) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'ALREADY_VERIFIED',
                    'message' => 'Email Anda sudah terverifikasi. Pengiriman ulang OTP pendaftaran tidak diperlukan.',
                ], Response::HTTP_CONFLICT);
            }

            $existingOtp = DB::table('email_otps')
                ->where('email', $user->email)
                ->where('purpose', $validated['purpose'])
                ->first();

            if ($existingOtp && ! empty($existingOtp->updated_at)) {
                $elapsed = Carbon::parse($existingOtp->updated_at)->diffInSeconds(now(), false);
                $remaining = self::OTP_RESEND_COOLDOWN_SECONDS - max(0, $elapsed);

                if ($remaining > 0) {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'OTP_RESEND_COOLDOWN',
                        'message' => "Terlalu banyak permintaan. Silakan tunggu {$remaining} detik sebelum meminta OTP baru.",
                        'data' => [
                            'retry_after_seconds' => $remaining,
                        ],
                    ], Response::HTTP_TOO_MANY_REQUESTS);
                }
            }

            $subject = $validated['purpose'] === 'reset_password'
                ? 'Kirim Ulang OTP Reset Password - SapaKota'
                : 'Kirim Ulang OTP Verifikasi - SapaKota';

            $otpResult = $this->issueAndSendOtp(
                $user->email,
                $user->nama_lengkap,
                $validated['purpose'],
                $subject
            );

            $data = [
                'email' => $user->email,
                'purpose' => $validated['purpose'],
                'otp_expires_in_minutes' => self::OTP_TTL_MINUTES,
                'resend_cooldown_seconds' => self::OTP_RESEND_COOLDOWN_SECONDS,
                'otp_delivery_failed' => ! $otpResult['sent'],
            ];

            if (! $otpResult['sent'] && config('app.debug')) {
                $data['debug_otp'] = $otpResult['otp'];
            }

            return response()->json([
                'success' => $otpResult['sent'],
                'error_code' => $otpResult['sent'] ? null : 'OTP_DELIVERY_FAILED',
                'message' => $otpResult['sent']
                    ? 'Kode OTP 5 digit baru telah dikirim ke email Anda.'
                    : 'Email OTP belum berhasil terkirim. Periksa folder Spam atau coba beberapa saat lagi.',
                'data' => $data,
            ], $otpResult['sent'] ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        }
    }

    public function login(Request $request): JsonResponse
    {
        try {
            $credentials = validator([
                'email' => $this->normalizeEmail($request->input('email')),
                'password' => $request->input('password'),
                'firebase_uid' => $this->trimNullable($request->input('firebase_uid')),
                'fcm_token' => $this->trimNullable($request->input('fcm_token')),
            ], [
                'email' => ['required', 'string', 'email', 'max:100'],
                'password' => ['required', 'string'],
                'firebase_uid' => ['nullable', 'string', 'max:128'],
                'fcm_token' => ['nullable', 'string', 'max:255'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $user = User::query()->where('email', $credentials['email'])->first();

            if (! $user || empty($user->password) || ! Hash::check($credentials['password'], $user->password)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'INVALID_CREDENTIALS',
                    'message' => 'Alamat email atau kata sandi tidak sesuai.',
                ], Response::HTTP_UNAUTHORIZED);
            }

            if ((int) $user->is_verified === 0) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'ACCOUNT_NOT_VERIFIED',
                    'message' => 'Akun belum diverifikasi. Silakan verifikasi kode OTP 5 digit yang dikirim ke email Anda.',
                ], Response::HTTP_FORBIDDEN);
            }

            if (! $user->isAktif()) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'ACCOUNT_INACTIVE',
                    'message' => 'Akun pengguna sedang berstatus nonaktif. Silakan hubungi administrator.',
                ], Response::HTTP_FORBIDDEN);
            }

            if (! empty($credentials['firebase_uid']) && ! empty($user->firebase_uid) && $user->firebase_uid !== $credentials['firebase_uid']) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'FIREBASE_UID_MISMATCH',
                    'message' => 'Identifikasi pengguna Firebase tidak sesuai dengan akun yang terdaftar.',
                ], Response::HTTP_CONFLICT);
            }

            $updates = [];
            if (! empty($credentials['firebase_uid']) && empty($user->firebase_uid)) {
                $updates['firebase_uid'] = $credentials['firebase_uid'];
            }
            if (! empty($credentials['fcm_token'])) {
                $updates['fcm_token'] = $credentials['fcm_token'];
            } elseif (empty($user->fcm_token)) {
                $updates['fcm_token'] = $this->generatePrefixedRandomToken('fcm_', 64);
            }
            if (! empty($updates)) {
                $user->forceFill($updates)->save();
            }

            $this->syncUserToFirebaseRealtimeDb($user);

            $token = $user->createToken('sapakota-mobile')->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'Autentikasi berhasil dilaksanakan.',
                'data' => [
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'user' => $this->formatUser($user),
                ],
            ], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        }
    }

    public function firebaseSync(Request $request): JsonResponse
    {
        try {
            $idToken = $this->trimNullable($request->input('id_token'));
            $requireIdToken = (bool) config('firebase.require_id_token', false);
            $webApiKey = trim((string) config('firebase.web_api_key', ''));

            $verifiedFirebaseUser = null;
            if ($idToken !== null) {
                if ($webApiKey === '') {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'FIREBASE_CONFIG_MISSING',
                        'message' => 'Konfigurasi kunci API web Firebase belum tersedia pada peladen.',
                    ], Response::HTTP_INTERNAL_SERVER_ERROR);
                }

                $verifiedFirebaseUser = $this->verifyFirebaseIdToken($idToken, $webApiKey);
                if (! $verifiedFirebaseUser) {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'INVALID_FIREBASE_TOKEN',
                        'message' => 'Token identitas Firebase tidak sah atau telah kedaluwarsa.',
                    ], Response::HTTP_UNAUTHORIZED);
                }
            } elseif ($requireIdToken) {
                throw ValidationException::withMessages([
                    'id_token' => ['Kolom token identitas Firebase wajib disertakan.'],
                ]);
            }

            $requestedUid = $this->trimNullable($request->input('firebase_uid'));
            $verifiedUid = $this->trimNullable($verifiedFirebaseUser['localId'] ?? null);

            if ($verifiedUid !== null && $requestedUid !== null && $verifiedUid !== $requestedUid) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'FIREBASE_UID_MISMATCH',
                    'message' => 'Identifikasi pengguna Firebase tidak sesuai dengan token identitas yang diverifikasi.',
                ], Response::HTTP_CONFLICT);
            }

            $rawFirebaseUid = $verifiedUid ?? $requestedUid;
            $rawEmail = $verifiedFirebaseUser['email'] ?? $request->input('email');
            $rawName = $verifiedFirebaseUser['displayName'] ?? $request->input('nama_lengkap');

            $validated = validator([
                'firebase_uid' => $rawFirebaseUid,
                'email' => $this->normalizeEmail($rawEmail),
                'nama_lengkap' => $this->trimNullable($rawName),
                'fcm_token' => $this->trimNullable($request->input('fcm_token')),
            ], [
                'firebase_uid' => ['required', 'string', 'max:128'],
                'email' => ['required', 'string', 'email', 'max:100'],
                'nama_lengkap' => ['nullable', 'string', 'max:100'],
                'fcm_token' => ['nullable', 'string', 'max:255'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $fcmToken = $validated['fcm_token'] ?? $this->generatePrefixedRandomToken('fcm_', 64);

            $user = User::query()
                ->where('firebase_uid', $validated['firebase_uid'])
                ->orWhere('email', $validated['email'])
                ->first();

            if (! $user) {
                $user = DB::transaction(function () use ($validated, $fcmToken) {
                    return User::create([
                        'firebase_uid' => $validated['firebase_uid'],
                        'email' => $validated['email'],
                        'nama_lengkap' => $validated['nama_lengkap'] ?? Str::before($validated['email'], '@'),
                        'password' => Str::random(64),
                        'is_verified' => 1,
                        'email_verified_at' => now(),
                        'role' => 'warga',
                        'status' => 'aktif',
                        'fcm_token' => $fcmToken,
                    ]);
                });
            } else {
                if (! $user->isAktif()) {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'ACCOUNT_INACTIVE',
                        'message' => 'Akun pengguna sedang berstatus nonaktif. Silakan hubungi administrator.',
                    ], Response::HTTP_FORBIDDEN);
                }

                if (! empty($user->firebase_uid) && $user->firebase_uid !== $validated['firebase_uid']) {
                    return response()->json([
                        'success' => false,
                        'error_code' => 'EMAIL_LINKED_OTHER_UID',
                        'message' => 'Alamat email tersebut telah tertaut dengan akun autentikasi Firebase yang berbeda.',
                    ], Response::HTTP_CONFLICT);
                }

                $updates = [];
                if (empty($user->firebase_uid)) {
                    $updates['firebase_uid'] = $validated['firebase_uid'];
                }
                if ((int) $user->is_verified === 0) {
                    $updates['is_verified'] = 1;
                }
                if (empty($user->email_verified_at)) {
                    $updates['email_verified_at'] = now();
                }
                if (! empty($validated['fcm_token'])) {
                    $updates['fcm_token'] = $validated['fcm_token'];
                } elseif (empty($user->fcm_token)) {
                    $updates['fcm_token'] = $fcmToken;
                }
                if (! empty($updates)) {
                    $user->forceFill($updates)->save();
                }
            }

            $this->syncUserToFirebaseRealtimeDb($user);

            $token = $user->createToken('sapakota-mobile')->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'Autentikasi Firebase berhasil disinkronkan.',
                'data' => [
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'user' => $this->formatUser($user),
                ],
            ], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        } catch (QueryException $e) {
            return $this->handleQueryException($e, 'Gagal menyinkronkan data akun pada basis data.');
        }
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        try {
            $validated = validator([
                'email' => $this->normalizeEmail($request->input('email')),
            ], [
                'email' => ['required', 'string', 'email', 'max:100'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $user = User::query()
                ->where('email', $validated['email'])
                ->where('status', 'aktif')
                ->first();

            $otpResult = ['sent' => false, 'otp' => null];
            if ($user) {
                $otpResult = $this->issueAndSendOtp(
                    $user->email,
                    $user->nama_lengkap,
                    'reset_password',
                    'Kode OTP Pemulihan Kata Sandi - SapaKota'
                );
            }

            $data = [
                'email' => $validated['email'],
                'otp_expires_in_minutes' => self::OTP_TTL_MINUTES,
            ];
            if ($user && ! $otpResult['sent'] && config('app.debug')) {
                $data['debug_otp'] = $otpResult['otp'];
            }

            return response()->json([
                'success' => true,
                'message' => 'Apabila alamat email terdaftar dan aktif, kode OTP 5 digit untuk reset kata sandi telah dikirimkan.',
                'data' => $data,
            ], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        }
    }

    public function verifyResetOtp(Request $request): JsonResponse
    {
        try {
            $validated = validator([
                'email' => $this->normalizeEmail($request->input('email')),
                'otp' => $this->trimNullable($request->input('otp')),
            ], [
                'email' => ['required', 'string', 'email', 'max:100'],
                'otp' => ['required', 'digits:5'],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $check = $this->verifyOtpRecord($validated['email'], 'reset_password', $validated['otp'], true);
            if (! $check['valid']) {
                return response()->json([
                    'success' => false,
                    'error_code' => $check['code'],
                    'message' => $check['message'],
                ], $check['status']);
            }

            $resetToken = Str::random(64);

            DB::table('email_otps')
                ->where('email', $validated['email'])
                ->where('purpose', 'reset_password')
                ->update([
                    'otp_hash' => Hash::make($resetToken),
                    'attempts' => 0,
                    'verified_at' => now(),
                    'updated_at' => now(),
                ]);

            return response()->json([
                'success' => true,
                'message' => 'Verifikasi OTP berhasil. Silakan masukkan kata sandi baru Anda.',
                'data' => [
                    'email' => $validated['email'],
                    'reset_token' => $resetToken,
                    'reset_allowed_minutes' => self::RESET_VERIFIED_TTL_MINUTES,
                ],
            ], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        }
    }

    public function resetPassword(Request $request): JsonResponse
    {
        try {
            $validated = validator([
                'email' => $this->normalizeEmail($request->input('email')),
                'reset_token' => $this->trimNullable($request->input('reset_token')),
                'password' => $request->input('password'),
                'password_confirmation' => $request->input('password_confirmation'),
            ], [
                'email' => ['required', 'string', 'email', 'max:100'],
                'reset_token' => ['required', 'string', 'size:64'],
                'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
            ], $this->pesanValidasi(), $this->namaAtribut())->validate();

            $record = DB::table('email_otps')
                ->where('email', $validated['email'])
                ->where('purpose', 'reset_password')
                ->first();

            if (! $record || empty($record->verified_at)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'OTP_NOT_VERIFIED',
                    'message' => 'Verifikasi OTP email belum dilakukan sebelum mengatur ulang kata sandi.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            if (Carbon::parse($record->verified_at)->addMinutes(self::RESET_VERIFIED_TTL_MINUTES)->isPast()) {
                DB::table('email_otps')
                    ->where('email', $validated['email'])
                    ->where('purpose', 'reset_password')
                    ->delete();

                return response()->json([
                    'success' => false,
                    'error_code' => 'RESET_SESSION_EXPIRED',
                    'message' => 'Sesi reset kata sandi telah kedaluwarsa. Silakan minta OTP baru.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            if (! Hash::check($validated['reset_token'], $record->otp_hash)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'INVALID_RESET_TOKEN',
                    'message' => 'Token reset kata sandi tidak sah.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $user = User::query()->where('email', $validated['email'])->first();
            if (! $user) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'DATA_NOT_FOUND',
                    'message' => 'Data pengguna tidak ditemukan.',
                ], Response::HTTP_NOT_FOUND);
            }

            if (! $user->isAktif()) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'ACCOUNT_INACTIVE',
                    'message' => 'Akun pengguna sedang berstatus nonaktif. Silakan hubungi administrator.',
                ], Response::HTTP_FORBIDDEN);
            }

            DB::transaction(function () use ($user, $validated) {
                $user->forceFill([
                    'password' => $validated['password'],
                ])->save();

                DB::table('email_otps')
                    ->where('email', $validated['email'])
                    ->where('purpose', 'reset_password')
                    ->delete();

                $user->tokens()->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Kata sandi berhasil diperbarui. Silakan masuk kembali.',
            ], Response::HTTP_OK);
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e);
        }
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Profil pengguna berhasil dimuat.',
            'data' => $this->formatUser($request->user()),
        ], Response::HTTP_OK);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Keluar dari sesi berhasil dilaksanakan.',
        ], Response::HTTP_OK);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()?->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Keluar dari seluruh perangkat berhasil dilaksanakan.',
        ], Response::HTTP_OK);
    }

    private function generateFiveDigitOtp(): string
    {
        return str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
    }

    private function issueAndSendOtp(string $email, string $fullName, string $purpose, string $subject): array
    {
        $otp = $this->generateFiveDigitOtp();

        DB::table('email_otps')->updateOrInsert(
            ['email' => $email, 'purpose' => $purpose],
            [
                'otp_hash' => Hash::make($otp),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES),
                'verified_at' => null,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $html = $this->getOtpTemplate($fullName, $otp, $purpose);

        try {
            Mail::html($html, function ($message) use ($email, $subject) {
                $message->to($email)->subject($subject);
            });

            return ['sent' => true, 'otp' => $otp];
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirimkan OTP ke email.', [
                'email' => $email,
                'purpose' => $purpose,
                'error' => $e->getMessage(),
            ]);

            return ['sent' => false, 'otp' => $otp];
        }
    }

    private function getOtpTemplate(string $fullName, string $otp, string $purpose = 'register'): string
    {
        $safeName = e($fullName);
        $safeOtp = e($otp);
        $year = date('Y');
        $ttl = self::OTP_TTL_MINUTES;

        $heading = $purpose === 'reset_password' ? 'Verifikasi OTP Reset Password' : 'Verifikasi Kode OTP';
        $contextText = $purpose === 'reset_password'
            ? 'Gunakan kode verifikasi di bawah ini untuk melanjutkan pemulihan kata sandi akun Anda:'
            : 'Gunakan kode verifikasi di bawah ini untuk mengaktifkan dan melanjutkan akses akun Anda:';

        return "
    <!DOCTYPE html>
    <html lang='id'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>{$heading} - SapaKota</title>
    </head>
    <body style='margin: 0; padding: 0; background-color: #f1f5f9; font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif;'>
        <table border='0' cellpadding='0' cellspacing='0' width='100%' style='padding: 40px 15px;'>
            <tr>
                <td align='center'>
                    <table border='0' cellpadding='0' cellspacing='0' width='100%' style='max-width: 500px; background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 10px 25px -5px rgba(15, 92, 94, 0.12); border: 1px solid #e2e8f0;'>
                        <tr>
                            <td align='center' style='background: linear-gradient(135deg, #1A8A8D 0%, #0F5C5E 55%, #08383A 100%); padding: 36px 24px;'>
                                <div style='display: inline-block; background-color: rgba(255, 255, 255, 0.14); padding: 12px; margin-bottom: 12px; border-radius: 8px;'>
                                    <svg width='28' height='28' viewBox='0 0 24 24' fill='none' stroke='#ffffff' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><rect x='3' y='11' width='18' height='11' rx='2' ry='2'></rect><path d='M7 11V7a5 5 0 0 1 10 0v4'></path></svg>
                                </div>
                                <h1 style='color: #ffffff; margin: 0; font-size: 22px; font-weight: 800; letter-spacing: -0.3px;'>SapaKota</h1>
                                <p style='color: #E3F1F1; margin: 6px 0 0 0; font-size: 12px; font-weight: 500;'>Pengaduan Fasilitas Umum &amp; Infrastruktur Kota</p>
                            </td>
                        </tr>
                        <tr>
                            <td style='padding: 36px 32px 28px 32px;'>
                                <h2 style='color: #0f172a; margin: 0 0 10px 0; font-size: 18px; font-weight: 700; text-align: left;'>{$heading}</h2>
                                <p style='color: #475569; margin: 0 0 24px 0; font-size: 14px; line-height: 1.6; text-align: left;'>
                                    Halo <b style='color: #0F5C5E;'>{$safeName}</b>,<br>
                                    {$contextText}
                                </p>
                                <div style='text-align: center; margin: 24px 0 28px 0;'>
                                    <div style='display: inline-block; background-color: #E3F1F1; border: 2px dashed #0F5C5E; padding: 18px 36px; border-radius: 6px;'>
                                        <span style='font-family: \"Courier New\", Courier, monospace; font-size: 38px; font-weight: 800; letter-spacing: 10px; color: #08383A;'>{$safeOtp}</span>
                                    </div>
                                </div>
                                <div style='background-color: #E3F1F1; border-left: 4px solid #1A8A8D; padding: 12px 16px; margin-bottom: 24px; border-radius: 4px;'>
                                    <p style='color: #08383A; margin: 0; font-size: 12px; line-height: 1.5; text-align: left;'>
                                        Kode ini berlaku selama <b>{$ttl} menit</b>. Jangan bagikan kode verifikasi ini kepada siapa pun.
                                    </p>
                                </div>
                                <p style='color: #64748b; margin: 0; font-size: 12px; line-height: 1.5; text-align: center;'>
                                    Jika Anda tidak melakukan permintaan ini, abaikan pesan email ini.
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <td style='background-color: #f8fafc; border-top: 1px solid #e2e8f0; padding: 20px 32px; text-align: center;'>
                                <p style='color: #0F5C5E; margin: 0; font-size: 11px; font-weight: 500;'>
                                    &copy; {$year} SapaKota. All rights reserved.
                                </p>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </body>
    </html>";
    }

    private function verifyOtpRecord(string $email, string $purpose, string $otp, bool $markVerified): array
    {
        $record = DB::table('email_otps')
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->first();

        if (! $record) {
            return [
                'valid' => false,
                'code' => 'OTP_NOT_FOUND',
                'message' => 'Kode OTP tidak ditemukan. Silakan minta kirim ulang OTP.',
                'status' => Response::HTTP_UNPROCESSABLE_ENTITY,
            ];
        }

        if (Carbon::parse($record->expires_at)->isPast()) {
            return [
                'valid' => false,
                'code' => 'OTP_EXPIRED',
                'message' => 'Kode OTP telah kedaluwarsa. Silakan kirim ulang OTP.',
                'status' => Response::HTTP_UNPROCESSABLE_ENTITY,
            ];
        }

        if ((int) $record->attempts >= self::OTP_MAX_ATTEMPTS) {
            return [
                'valid' => false,
                'code' => 'OTP_TOO_MANY_ATTEMPTS',
                'message' => 'Batas percobaan OTP terlampaui. Silakan kirim ulang OTP.',
                'status' => Response::HTTP_TOO_MANY_REQUESTS,
            ];
        }

        if (! Hash::check($otp, $record->otp_hash)) {
            DB::table('email_otps')
                ->where('id', $record->id)
                ->increment('attempts');

            return [
                'valid' => false,
                'code' => 'INVALID_OTP',
                'message' => 'Kode OTP yang dimasukkan tidak sesuai.',
                'status' => Response::HTTP_UNPROCESSABLE_ENTITY,
            ];
        }

        if ($markVerified) {
            DB::table('email_otps')
                ->where('id', $record->id)
                ->update([
                    'verified_at' => now(),
                    'updated_at' => now(),
                ]);
        }

        return ['valid' => true];
    }

    private function generateAlphanumericToken(int $length = 64): string
    {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $maxIndex = strlen($chars) - 1;
        $result = '';

        for ($i = 0; $i < $length; $i++) {
            $result .= $chars[random_int(0, $maxIndex)];
        }

        return $result;
    }

    private function generatePrefixedRandomToken(string $prefix, int $length = 64): string
    {
        return $prefix . $this->generateAlphanumericToken($length);
    }

    private function generateUniqueFirebaseUid(): string
    {
        do {
            $candidate = $this->generatePrefixedRandomToken('fuid_', 64);
        } while (User::query()->where('firebase_uid', $candidate)->exists());

        return $candidate;
    }

    private function syncUserToFirebaseRealtimeDb(User $user): void
    {
        if (empty($user->firebase_uid) || ! class_exists(FirebaseService::class)) {
            return;
        }

        try {
            app(FirebaseService::class)->syncUserProfile($user->firebase_uid, [
                'id_user' => $user->id_user,
                'nama_lengkap' => $user->nama_lengkap,
                'email' => $user->email,
                'role' => $user->role,
                'status' => $user->status,
                'id_instansi' => $user->id_instansi,
                'fcm_token' => $user->fcm_token,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal menyinkronkan data pengguna ke Firebase Realtime Database.', [
                'id_user' => $user->id_user,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function verifyFirebaseIdToken(string $idToken, string $webApiKey): ?array
    {
        try {
            $response = Http::timeout(10)->post(
                'https://identitytoolkit.googleapis.com/v1/accounts:lookup',
                [
                    'key' => $webApiKey,
                    'idToken' => $idToken,
                ]
            );

            if ($response->failed()) {
                return null;
            }

            $users = $response->json('users');
            if (! is_array($users) || empty($users[0]['localId'])) {
                return null;
            }

            return $users[0];
        } catch (\Throwable $e) {
            Log::warning('Gagal memverifikasi token identitas Firebase.', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function trimNullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizeEmail(mixed $value): ?string
    {
        $trimmed = $this->trimNullable($value);
        return $trimmed === null ? null : strtolower($trimmed);
    }

    private function formatUser(User $user): array
    {
        return [
            'id_user' => $user->id_user,
            'firebase_uid' => $user->firebase_uid,
            'id_instansi' => $user->id_instansi,
            'nama_lengkap' => $user->nama_lengkap,
            'email' => $user->email,
            'email_verified_at' => optional($user->email_verified_at)->toIso8601String(),
            'jenis_kelamin' => $user->jenis_kelamin,
            'provinsi' => $user->provinsi,
            'kabupaten' => $user->kabupaten,
            'kecamatan' => $user->kecamatan,
            'kelurahan' => $user->kelurahan,
            'rt_rw' => $user->rt_rw,
            'alamat' => $user->alamat,
            'no_hp' => $user->no_hp,
            'role' => $user->role,
            'status' => $user->status,
            'foto_profil' => $user->foto_profil,
            'is_verified' => (int) $user->is_verified,
            'fcm_token' => $user->fcm_token,
            'created_at' => optional($user->created_at)->toIso8601String(),
        ];
    }

    private function namaAtribut(): array
    {
        return [
            'nama_lengkap' => 'nama lengkap',
            'email' => 'alamat email',
            'password' => 'kata sandi',
            'password_confirmation' => 'konfirmasi kata sandi',
            'otp' => 'kode OTP',
            'purpose' => 'tujuan OTP',
            'firebase_uid' => 'identifikasi pengguna Firebase',
            'id_token' => 'token identitas Firebase',
            'fcm_token' => 'token perangkat notifikasi',
            'reset_token' => 'token reset kata sandi',
        ];
    }

    private function pesanValidasi(): array
    {
        return [
            'required' => 'Kolom :attribute wajib diisi.',
            'string' => 'Kolom :attribute harus berupa teks.',
            'email' => 'Kolom :attribute harus memenuhi format alamat email yang sah.',
            'digits' => 'Kolom :attribute harus terdiri atas tepat :digits angka.',
            'min.string' => 'Kolom :attribute sekurang-kurangnya terdiri atas :min karakter.',
            'max.string' => 'Kolom :attribute paling banyak terdiri atas :max karakter.',
            'unique' => 'Nilai kolom :attribute telah terdaftar dan tidak diperkenankan ganda.',
            'confirmed' => 'Konfirmasi :attribute tidak sesuai dengan :attribute yang dimasukkan.',
            'password.min' => 'Kata sandi sekurang-kurangnya terdiri atas :min karakter.',
            'password.letters' => 'Kata sandi harus memuat sekurang-kurangnya satu huruf.',
            'password.numbers' => 'Kata sandi harus memuat sekurang-kurangnya satu angka.',
            'size.string' => 'Kolom :attribute harus terdiri atas tepat :size karakter.',
        ];
    }

    private function validationErrorResponse(ValidationException $e): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error_code' => 'VALIDATION_FAILED',
            'message' => 'Validasi data tidak terpenuhi. Mohon periksa kembali isian Anda.',
            'errors' => $e->errors(),
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function handleQueryException(QueryException $e, string $fallbackMessage): JsonResponse
    {
        if (($e->errorInfo[0] ?? null) === '23000' && ($e->errorInfo[1] ?? null) === 1062) {
            return response()->json([
                'success' => false,
                'error_code' => 'DATABASE_CONFLICT',
                'message' => 'Alamat email atau identifikasi pengguna Firebase telah terdaftar.',
            ], Response::HTTP_CONFLICT);
        }

        return response()->json([
            'success' => false,
            'error_code' => 'DATABASE_ERROR',
            'message' => $fallbackMessage,
        ], Response::HTTP_INTERNAL_SERVER_ERROR);
    }
}
