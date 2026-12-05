<?php

namespace App\Platform\Messaging\Drivers;

use App\Platform\Identity\Store\DeviceRegistry;
use App\Platform\Messaging\Contracts\ChannelDriver;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\Priority;
use App\Platform\Messaging\OutgoingMessage;
use App\Platform\Messaging\SendResult;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Push through Firebase Cloud Messaging's HTTP v1 API, without a library (decision 67).
 * The address is the person's user ID; the message goes to each of their signed-in devices
 * that has a push token, and tokens FCM no longer knows are forgotten.
 */
final class FcmDriver implements ChannelDriver
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function __construct(private readonly DeviceRegistry $devices) {}

    public function channel(): Channel
    {
        return Channel::Push;
    }

    public function provider(): string
    {
        return 'fcm';
    }

    public function send(OutgoingMessage $message): SendResult
    {
        $tokens = $this->devices->pushTokensFor((int) $message->to);

        if ($tokens === []) {
            return SendResult::failed('no_device');
        }

        $accepted = null;
        $error = 'fcm_error';

        foreach ($tokens as $token) {
            $response = $this->post($token, $message);

            if ($response->successful()) {
                $accepted ??= (string) $response->json('name');

                continue;
            }

            // Only a token FCM says is gone is forgotten; a 400 may be our own mistake, not the device's.
            $codes = collect((array) $response->json('error.details'))->pluck('errorCode')->all();
            if ($response->status() === 404 || in_array('UNREGISTERED', $codes, true)) {
                $this->devices->forgetPushToken($token);
                $error = 'unregistered';
            } else {
                $error = 'fcm_'.$response->status();
            }
        }

        return $accepted === null ? SendResult::failed($error) : SendResult::accepted($accepted);
    }

    private function post(string $token, OutgoingMessage $message): Response
    {
        $urgent = $message->priority !== Priority::Normal;
        $data = array_map(fn ($value) => (string) $value, array_filter($message->data, fn ($value) => is_scalar($value)));

        return Http::withToken($this->accessToken())
            ->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$this->credentials()['project_id']}/messages:send", ['message' => [
                'token' => $token,
                'notification' => ['title' => $message->subject ?? mb_substr($message->body, 0, 60), 'body' => $message->body],
                'data' => $data === [] ? (object) [] : $data,
                'android' => ['priority' => $urgent ? 'high' : 'normal'],
                'apns' => ['headers' => ['apns-priority' => $urgent ? '10' : '5']],
            ]]);
    }

    /** An OAuth access token for the service account, kept for 55 of its 60 minutes. */
    private function accessToken(): string
    {
        return Cache::remember('fcm:access-token', 3300, function (): string {
            $credentials = $this->credentials();
            $now = time();
            $segments = [
                self::base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                self::base64Url((string) json_encode([
                    'iss' => $credentials['client_email'],
                    'scope' => self::SCOPE,
                    'aud' => $credentials['token_uri'],
                    'iat' => $now,
                    'exp' => $now + 3600,
                ])),
            ];

            if (! openssl_sign(implode('.', $segments), $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('The FCM service account key could not sign the token request.');
            }

            $response = Http::asForm()->timeout(10)->post($credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => implode('.', [...$segments, self::base64Url($signature)]),
            ])->throw();

            return (string) $response->json('access_token');
        });
    }

    /** @return array{project_id: string, client_email: string, private_key: string, token_uri: string} */
    private function credentials(): array
    {
        $path = (string) config('services.fcm.credentials');
        $json = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($json) || ! isset($json['project_id'], $json['client_email'], $json['private_key'])) {
            throw new RuntimeException('FCM_CREDENTIALS must point to a Firebase service account key file.');
        }

        return [
            'project_id' => (string) $json['project_id'],
            'client_email' => (string) $json['client_email'],
            'private_key' => (string) $json['private_key'],
            'token_uri' => (string) ($json['token_uri'] ?? 'https://oauth2.googleapis.com/token'),
        ];
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
