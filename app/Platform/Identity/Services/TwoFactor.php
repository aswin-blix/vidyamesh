<?php

namespace App\Platform\Identity\Services;

use App\Platform\Identity\Models\User;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step sign-in with an authenticator app (TOTP), plus single-use recovery codes.
 */
final class TwoFactor
{
    public function __construct(
        private readonly Google2FA $engine,
        private readonly Cache $cache,
    ) {}

    public function newSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    /** The otpauth:// address an authenticator app scans as a QR code. */
    public function provisioningUri(User $user, string $secret): string
    {
        return $this->engine->getQRCodeUrl('Vidyamesh', (string) ($user->email ?? $user->mobile), $secret);
    }

    /** The otpauth:// address as a QR code: an SVG image in a data: address, for an <img>. */
    public function qrCode(string $uri): string
    {
        $options = new QROptions(['outputInterface' => QRMarkupSVG::class, 'outputBase64' => true, 'addQuietzone' => true, 'quietzoneSize' => 2]);

        return (new QRCode($options))->render($uri);
    }

    /**
     * Checks an authenticator code, allowing one 30-second step of clock drift.
     * A code that has been used once is refused afterwards.
     */
    public function verifyCode(User $user, string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        $usedKey = 'identity:2fa:last:'.$user->id;
        $lastStep = $this->cache->get($usedKey);

        // Given a previous step, the library returns the step that matched, and only accepts later ones.
        $step = $this->engine->verifyKeyNewer($secret, $code, is_int($lastStep) ? $lastStep : 0, 1);

        if (! is_int($step)) {
            return false;
        }

        $this->cache->put($usedKey, $step, 120);

        return true;
    }

    /** @return list<string> */
    public function newRecoveryCodes(): array
    {
        return array_map(
            fn () => Str::lower(Str::random(5)).'-'.Str::lower(Str::random(5)),
            range(1, (int) config('identity.two_factor.recovery_codes')),
        );
    }

    /** Uses up a recovery code. True if it was one of the user's unused codes. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $code = Str::lower(trim($code));
        $codes = $user->two_factor_recovery_codes ?? [];
        $index = array_search($code, $codes, true);

        if ($index === false) {
            return false;
        }

        unset($codes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }
}
