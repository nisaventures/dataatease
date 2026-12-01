<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Time-based one-time passwords (authenticator apps such as Google
 * Authenticator, Microsoft Authenticator, 1Password, Authy).
 */
class TwoFactorService
{
    public function __construct(protected Google2FA $engine)
    {
        $this->engine->setWindow(1); // accept the previous/next 30-second code for clock drift
    }

    public function generateSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    /** @return list<string> */
    public function generateRecoveryCodes(int $count = 8): array
    {
        return collect(range(1, $count))
            ->map(fn () => strtoupper(Str::random(5).'-'.Str::random(5)))
            ->all();
    }

    public function verify(string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);

        return strlen($code) === 6 && ctype_digit($code) && $this->engine->verifyKey($secret, $code);
    }

    /** Current code for a secret (used by automated tests). */
    public function currentCode(string $secret): string
    {
        return $this->engine->getCurrentOtp($secret);
    }

    public function qrCodeSvg(Authenticatable $user, string $secret): string
    {
        $url = $this->engine->getQRCodeUrl(config('app.name'), $user->email, $secret);

        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($url);

        // Strip the XML declaration so the SVG can be embedded inline.
        return trim(substr($svg, strpos($svg, "\n") + 1));
    }
}
