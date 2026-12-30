<?php

namespace App\Services\Documents;

use App\Services\Notification\LetterBrand;
use App\Services\Theme\UploadedLogos;
use Illuminate\Support\Facades\Storage;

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

        $logo = LetterBrand::firstDrawable(pictures: [$chosen, ...app(UploadedLogos::class)->onAPaper()]);

        return $logo === null ? base_path(self::OFFICIAL) : self::onTheDisk(address: $logo) ?? $logo;
    }

    /**
     * The file behind the address of an upload. A paper is printed on the server that keeps the file, and a server does not always reach itself by its own name: asked for over the web,
     * the logo was then a red cross. The host is not looked at, because a kept setting may hold the name another request came in by; what lies with a storage service is not found here.
     */
    private static function onTheDisk(string $address): ?string
    {
        $isAnUpload = preg_match('#/storage/(?:app/public/)?(?<file>(?!.*\.\./).+)$#', rawurldecode((string) parse_url($address, PHP_URL_PATH)), $its) === 1;

        return $isAnUpload && Storage::disk('public')->exists($its['file']) ? Storage::disk('public')->path($its['file']) : null;
    }
}
