<?php

namespace App\Services;

use App\Models\FcmToken;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmService
{
    private const OAUTH_TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const OAUTH_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const TOKEN_CACHE_KEY = 'flat_kharch_fcm_access_token';
    private const TOKEN_CACHE_SECONDS = 3000;

    public function isConfigured(): bool
    {
        if (!(bool) config('services.firebase.enabled', false)) {
            return false;
        }

        return $this->resolveCredentials() !== null;
    }

    public function registerToken(
        int $userId,
        string $token,
        int $deviceType = FcmToken::DEVICE_WEB,
        ?string $deviceName = null
    ): FcmToken {
        $cleanToken = trim($token);
        $tokenHash = hash('sha256', $cleanToken);
        $normalizedDeviceType = in_array($deviceType, [
            FcmToken::DEVICE_WEB,
            FcmToken::DEVICE_ANDROID,
            FcmToken::DEVICE_IOS,
        ], true) ? $deviceType : FcmToken::DEVICE_WEB;

        $cleanDeviceName = $deviceName !== null && trim($deviceName) !== ''
            ? mb_substr(trim($deviceName), 0, 120)
            : null;

        $now = Carbon::now('Asia/Kolkata');

        DB::beginTransaction();
        try {
            $existing = FcmToken::where('token_hash', $tokenHash)->first();
            if ($existing) {
                $existing->update([
                    'user_id'      => $userId,
                    'token'        => $cleanToken,
                    'device_type'  => $normalizedDeviceType,
                    'device_name'  => $cleanDeviceName ?? $existing->device_name,
                    'last_used_at' => $now,
                    'status'       => FcmToken::STATUS_ACTIVE,
                    'updated_by'   => $userId,
                ]);

                DB::commit();
                return $existing->fresh();
            }

            $created = FcmToken::create([
                'user_id'      => $userId,
                'token'        => $cleanToken,
                'token_hash'   => $tokenHash,
                'device_type'  => $normalizedDeviceType,
                'device_name'  => $cleanDeviceName,
                'last_used_at' => $now,
                'status'       => FcmToken::STATUS_ACTIVE,
                'added_by'     => $userId,
                'updated_by'   => $userId,
            ]);

            DB::commit();
            return $created;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function unregisterToken(int $userId, string $token): bool
    {
        $tokenHash = hash('sha256', trim($token));

        DB::beginTransaction();
        try {
            $record = FcmToken::where('token_hash', $tokenHash)
                ->where('user_id', $userId)
                ->first();

            if (!$record) {
                DB::rollBack();
                return false;
            }

            $record->update([
                'status'     => FcmToken::STATUS_INACTIVE,
                'updated_by' => $userId,
            ]);

            DB::commit();
            return true;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function getActiveTokensForUsers(Collection|array $userIds): Collection
    {
        $ids = collect($userIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return FcmToken::active()
            ->whereIn('user_id', $ids->all())
            ->get();
    }

    public function sendToUsers(
        Collection|array $userIds,
        string $title,
        string $body,
        array $data = [],
        ?string $actionUrl = null
    ): array {
        $result = [
            'configured'  => $this->isConfigured(),
            'total'       => 0,
            'sent'        => 0,
            'failed'      => 0,
            'deactivated' => 0,
        ];

        if (!$result['configured']) {
            return $result;
        }

        $tokens = $this->getActiveTokensForUsers($userIds);
        if ($tokens->isEmpty()) {
            return $result;
        }

        $result['total'] = $tokens->count();

        $credentials = $this->resolveCredentials();
        if ($credentials === null) {
            return $result;
        }

        $accessToken = $this->getAccessToken($credentials);
        if ($accessToken === null) {
            $result['failed'] = $result['total'];
            return $result;
        }

        $endpoint = sprintf(
            'https://fcm.googleapis.com/v1/projects/%s/messages:send',
            $credentials['project_id']
        );

        $timeout = max(5, (int) config('services.firebase.timeout', 15));
        $frontendUrl = rtrim((string) config('app.frontend_url', 'https://flat-kharch.vercel.app'), '/');
        $targetLink = $this->resolveTargetLink($frontendUrl, $actionUrl);
        $stringData = $this->stringifyData(array_merge($data, [
            'title'      => $title,
            'body'       => $body,
            'action_url' => $actionUrl ?: '/dashboard',
        ]));

        foreach ($tokens as $deviceToken) {
            try {
                $payload = [
                    'message' => [
                        'token' => $deviceToken->token,
                        'notification' => [
                            'title' => $title,
                            'body'  => $body,
                        ],
                        'data' => $stringData,
                        'android' => [
                            'priority' => 'high',
                            'notification' => [
                                'sound' => 'default',
                            ],
                        ],
                        'webpush' => [
                            'headers' => [
                                'Urgency' => 'high',
                            ],
                            'notification' => [
                                'title'              => $title,
                                'body'               => $body,
                                'icon'               => $frontendUrl . '/pwa-icons/icon-192x192.png',
                                'badge'              => $frontendUrl . '/pwa-icons/icon-192x192.png',
                                'tag'                => $stringData['tag'] ?? 'flat-kharch-' . ($stringData['type'] ?? 'general'),
                                'renotify'           => true,
                                'silent'             => false,
                                'requireInteraction' => false,
                                'vibrate'            => [200, 100, 200],
                            ],
                            'fcm_options' => [
                                'link' => $targetLink,
                            ],
                        ],
                    ],
                ];

                $response = Http::withToken($accessToken)
                    ->timeout($timeout)
                    ->acceptJson()
                    ->post($endpoint, $payload);

                if ($response->successful()) {
                    $result['sent']++;
                    continue;
                }

                $result['failed']++;
                $errorCode = $this->extractFcmErrorCode($response->json());

                if (in_array($errorCode, ['UNREGISTERED', 'SENDER_ID_MISMATCH', 'INVALID_ARGUMENT'], true)
                    && ($errorCode !== 'INVALID_ARGUMENT' || str_contains(strtolower($response->body()), 'registration token'))) {
                    DB::beginTransaction();
                    try {
                        $deviceToken->update([
                            'status'     => FcmToken::STATUS_INACTIVE,
                            'updated_by' => null,
                        ]);
                        DB::commit();
                        $result['deactivated']++;
                    } catch (Throwable $exception) {
                        DB::rollBack();
                        Log::warning('Failed to deactivate stale FCM token.', [
                            'fcm_token_id' => $deviceToken->id,
                            'error'        => $exception->getMessage(),
                        ]);
                    }
                    continue;
                }

                Log::warning('FCM send failed for device token.', [
                    'fcm_token_id' => $deviceToken->id,
                    'user_id'      => $deviceToken->user_id,
                    'status'       => $response->status(),
                    'error_code'   => $errorCode,
                ]);
            } catch (Throwable $exception) {
                $result['failed']++;
                Log::warning('FCM send threw an exception.', [
                    'fcm_token_id' => $deviceToken->id,
                    'user_id'      => $deviceToken->user_id,
                    'error'        => $exception->getMessage(),
                ]);
            }
        }

        return $result;
    }

    public function resolveCredentials(): ?array
    {
        $rawBase64 = trim((string) config('services.firebase.credentials_base64', ''));
        if ($rawBase64 !== '') {
            $decoded = base64_decode($rawBase64, true);
            if ($decoded !== false) {
                $parsed = $this->parseCredentialsJson($decoded);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }

        $rawJson = trim((string) config('services.firebase.credentials_json', ''));
        if ($rawJson !== '') {
            $parsed = $this->parseCredentialsJson($rawJson);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        $projectId = trim((string) config('services.firebase.project_id', ''));
        $clientEmail = trim((string) config('services.firebase.client_email', ''));
        $privateKey = $this->normalizePrivateKey((string) config('services.firebase.private_key', ''));

        if ($projectId !== '' && $clientEmail !== '' && $privateKey !== '') {
            return [
                'project_id'   => $projectId,
                'client_email' => $clientEmail,
                'private_key'  => $privateKey,
            ];
        }

        return null;
    }

    protected function parseCredentialsJson(string $json): ?array
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }

        $projectId = trim((string) ($data['project_id'] ?? ''));
        $clientEmail = trim((string) ($data['client_email'] ?? ''));
        $privateKey = $this->normalizePrivateKey((string) ($data['private_key'] ?? ''));

        if ($projectId === '' || $clientEmail === '' || $privateKey === '') {
            return null;
        }

        return [
            'project_id'   => $projectId,
            'client_email' => $clientEmail,
            'private_key'  => $privateKey,
        ];
    }

    protected function normalizePrivateKey(string $privateKey): string
    {
        $trimmed = trim($privateKey);
        if ($trimmed === '') {
            return '';
        }

        return str_replace(['\\n', "\r\n"], ["\n", "\n"], $trimmed);
    }

    protected function getAccessToken(array $credentials): ?string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $jwt = $this->createSignedJwt($credentials['client_email'], $credentials['private_key']);
            if ($jwt === null) {
                return null;
            }

            $response = Http::asForm()
                ->timeout(max(5, (int) config('services.firebase.timeout', 15)))
                ->post(self::OAUTH_TOKEN_URL, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion'  => $jwt,
                ]);

            if (!$response->successful()) {
                Log::warning('FCM OAuth token exchange failed.', [
                    'status' => $response->status(),
                ]);
                return null;
            }

            $accessToken = (string) ($response->json('access_token') ?? '');
            if ($accessToken === '') {
                return null;
            }

            $expiresIn = (int) ($response->json('expires_in') ?? 3600);
            $cacheTtl = max(60, min(self::TOKEN_CACHE_SECONDS, $expiresIn - 300));
            Cache::put(self::TOKEN_CACHE_KEY, $accessToken, $cacheTtl);

            return $accessToken;
        } catch (Throwable $exception) {
            Log::warning('FCM OAuth token exchange threw an exception.', [
                'error' => $exception->getMessage(),
            ]);
            return null;
        }
    }

    protected function createSignedJwt(string $clientEmail, string $privateKey): ?string
    {
        $now = time();
        $header = $this->base64UrlEncode((string) json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ]));
        $claimSet = $this->base64UrlEncode((string) json_encode([
            'iss'   => $clientEmail,
            'scope' => self::OAUTH_SCOPE,
            'aud'   => self::OAUTH_TOKEN_URL,
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));

        $signatureInput = $header . '.' . $claimSet;
        $signature = '';

        $signed = openssl_sign($signatureInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (!$signed) {
            Log::warning('FCM JWT signing failed. Verify FIREBASE private key format.');
            return null;
        }

        return $signatureInput . '.' . $this->base64UrlEncode($signature);
    }

    protected function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    protected function stringifyData(array $data): array
    {
        $normalized = [];
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            $normalized[(string) $key] = is_bool($value)
                ? ($value ? '1' : '0')
                : (is_scalar($value) ? (string) $value : (string) json_encode($value));
        }

        return $normalized;
    }

    protected function resolveTargetLink(string $frontendUrl, ?string $actionUrl): string
    {
        $path = trim((string) $actionUrl);
        if ($path === '') {
            return $frontendUrl . '/dashboard';
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return $frontendUrl . '/' . ltrim($path, '/');
    }

    protected function extractFcmErrorCode(?array $json): string
    {
        $details = $json['error']['details'] ?? [];
        if (is_array($details)) {
            foreach ($details as $detail) {
                if (is_array($detail) && isset($detail['errorCode'])) {
                    return strtoupper((string) $detail['errorCode']);
                }
            }
        }

        return strtoupper((string) ($json['error']['status'] ?? ''));
    }
}
