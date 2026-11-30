<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Config\Parameters;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use LogicException;
use PragmaRX\Google2FA\Google2FA;

/** AUTH-004: menyiapkan rahasia TOTP (belum aktif sampai dikonfirmasi). Rahasia tersimpan terenkripsi. */
class BeginMfaEnrollment
{
    public function __construct(private readonly Parameters $parameters) {}

    /** @return array{secret: string, url: string, qr: string} */
    public function handle(User $user): array
    {
        if ($user->hasConfirmedMfa()) {
            throw new LogicException('MFA sudah aktif; pendaftaran ulang tidak tersedia.'); // TODO-DEC-08: prosedur reset MFA oleh admin
        }

        $google = new Google2FA;
        $secret = $user->two_factor_secret ?: $google->generateSecretKey();

        if ($user->two_factor_secret !== $secret) {
            $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null])->save();
        }

        $url = $google->getQRCodeUrl($this->parameters->get('auth.mfa.issuer'), $user->email, $secret); // TODO-DEC-08
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($url);

        return ['secret' => $secret, 'url' => $url, 'qr' => preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg)];
    }
}
