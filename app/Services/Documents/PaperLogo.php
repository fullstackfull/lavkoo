<?php

namespace App\Services\Documents;

use App\Services\Notification\LetterBrand;
use App\Services\Theme\UploadedLogos;

/** The logo at the head of a printed document, as the invoice settings of the panel choose it: their own picture, or the logo the site shows. */
final class PaperLogo
{
    private const OFFICIAL = 'public/assets/lavkoo/mail/logo-green.png';

    /** Null where the settings say that documents carry no logo. */
    public static function path(): ?string
    {
        $settings = (array) getWebConfig(name: 'invoice_settings');

        if (isset($settings['invoice_logo_status']) && (int) $settings['invoice_logo_status'] !== 1) {
            return null;
        }

        $chosen = ($settings['invoice_logo_type'] ?? 'default') === 'custom' && isset($settings['image'])
            ? imagePathProcessing(imageData: $settings['image'], path: 'company')
            : null;

        return LetterBrand::firstDrawable(pictures: [$chosen, ...app(UploadedLogos::class)->onAPaper()]) ?? base_path(self::OFFICIAL);
    }
}
