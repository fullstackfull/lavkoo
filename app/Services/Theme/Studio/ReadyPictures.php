<?php

namespace App\Services\Theme\Studio;

/**
 * The demonstration pictures that come with the beauty shop: made for it in the brand's own colours, with an empty side for words and no word, logo or real
 * product in them. Each stands in a cut for the website, a phone, the app and a square, and any of them is exchanged for the shop's own in the media manager.
 *
 * `docs/theme-v2/READY_PICTURES.md` is the register of them, written from here.
 */
final class ReadyPictures
{
    /** Below `public/`: the end of the address on every host, whichever folder its domain points at. */
    public const FOLDER = '/assets/lavkoo/beauty/';

    private const PREFIX = 'ready:';

    /** What each cut is for, by the version of a picture field that takes it. */
    public const CUTS = [
        'desktop' => ['size' => [1920, 720], 'version' => null, 'platform' => 'website'],
        'phone' => ['size' => [1080, 1350], 'version' => 'mobile', 'platform' => 'website_on_a_phone'],
        'app' => ['size' => [1080, 720], 'version' => 'app', 'platform' => 'customer_app'],
        'square' => ['size' => [800, 800], 'version' => null, 'platform' => 'cards_everywhere'],
    ];

    private const SCENES = [
        'skincare' => ['tone' => 'light', 'component' => 'hero_banner', 'ar' => 'عبوات عناية بالبشرة على قاعدة حجرية بين أوراق خضراء', 'en' => 'Skin care bottles on a stone base among green leaves'],
        'makeup' => ['tone' => 'light', 'component' => 'hero_banner', 'ar' => 'أقلام حمرة وعلب بودرة على خلفية وردية', 'en' => 'Lipsticks and powder compacts on a rose ground'],
        'fragrance' => ['tone' => 'dark', 'component' => 'hero_banner', 'ar' => 'زجاجتا عطر على قواعد خضراء داكنة', 'en' => 'Two perfume bottles on deep green stands'],
        'haircare' => ['tone' => 'light', 'component' => 'editorial_collection', 'ar' => 'عبوات عناية بالشعر أمام خلفية بلون الميرمية', 'en' => 'Hair care bottles before a sage wall'],
        'personal' => ['tone' => 'light', 'component' => 'promotional_banner', 'ar' => 'مناشف بيضاء وصابون وعبوات عناية بالجسم', 'en' => 'White towels, soap and body care bottles'],
        'wellness' => ['tone' => 'light', 'component' => 'promotional_banner', 'ar' => 'شمعة مضاءة وأحجار ملساء وزجاجة داكنة', 'en' => 'A lit candle, smooth stones and a dark bottle'],
        'premium' => ['tone' => 'dark', 'component' => 'editorial_collection', 'ar' => 'كريم وسيروم على رخام أمام قوس بلون الشمبانيا', 'en' => 'Cream and serum on marble before a champagne arch'],
        'gifts' => ['tone' => 'light', 'component' => 'banner_mosaic', 'ar' => 'علب هدايا بشرائط وزجاجة عطر', 'en' => 'Gift boxes with ribbons and a perfume bottle'],
        'season' => ['tone' => 'dark', 'component' => 'campaign_takeover', 'ar' => 'فانوسان ذهبيان وزجاجة عطر في إضاءة مسائية', 'en' => 'Two golden lanterns and a perfume bottle in evening light'],
        'routine' => ['tone' => 'light', 'component' => 'routine', 'ar' => 'أربع عبوات عناية على قواعد متدرجة', 'en' => 'Four care bottles on rising stands'],
        'sun' => ['tone' => 'light', 'component' => 'split_banner', 'ar' => 'عبوتا عناية صيفية بين أوراق خضراء', 'en' => 'Two summer care bottles among green leaves'],
        'men' => ['tone' => 'dark', 'component' => 'promotional_banner', 'ar' => 'مجموعة عناية رجالية بعبوات داكنة', 'en' => 'A care set for men in dark bottles'],
        'brushes' => ['tone' => 'light', 'component' => 'split_banner', 'ar' => 'فرش مكياج في كوب أخضر وأقلام حمرة', 'en' => 'Make-up brushes in a green cup beside lipsticks'],
        'glasswall' => ['tone' => 'light', 'component' => 'banner_strip', 'cuts' => ['desktop', 'phone'], 'ar' => 'ألواح زجاجية متداخلة وكرات ملونة', 'en' => 'Overlapping glass panes and coloured spheres'],
        'silk' => ['tone' => 'light', 'component' => 'banner_strip', 'cuts' => ['desktop', 'phone'], 'ar' => 'طيات قماش عاجية', 'en' => 'Folds of ivory cloth'],
        'silk_forest' => ['tone' => 'dark', 'component' => 'banner_strip', 'cuts' => ['desktop', 'phone'], 'ar' => 'طيات قماش خضراء داكنة', 'en' => 'Folds of deep green cloth'],
        'silk_rose' => ['tone' => 'light', 'component' => 'banner_strip', 'cuts' => ['desktop', 'phone'], 'ar' => 'طيات قماش وردية', 'en' => 'Folds of rose cloth'],
        'silk_sage' => ['tone' => 'light', 'component' => 'banner_strip', 'cuts' => ['desktop', 'phone'], 'ar' => 'طيات قماش بلون الميرمية', 'en' => 'Folds of sage cloth'],
    ];

    /** @return array<string, array{tone: string, component: string, cuts: array<int, string>, ar: string, en: string}> */
    public static function scenes(): array
    {
        return array_map(static fn (array $scene): array => $scene + ['cuts' => array_keys(self::CUTS)], self::SCENES);
    }

    public static function address(string $scene, string $cut = 'desktop'): string
    {
        return ShippedPictures::address(path: self::path(scene: $scene, cut: $cut));
    }

    /**
     * The addresses that fill one picture field: the picture itself, and beside it the one for a phone and the one for the app where the field has room for them.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, string>
     */
    public static function filling(string $key, string $scene, string $cut, array $field): array
    {
        $filled = [$key => self::address(scene: $scene, cut: $cut)];

        foreach ($cut === 'desktop' && !empty($field['versions']) ? self::scenes()[$scene]['cuts'] : [] as $other) {
            if (self::CUTS[$other]['version'] !== null) {
                $filled["{$key}_" . self::CUTS[$other]['version']] = self::address(scene: $scene, cut: $other);
            }
        }

        return $filled;
    }

    /** @return array<int, array<string, mixed>> as the media manager lists pictures */
    public static function shelf(string $words, bool $inArabic): array
    {
        $shelf = [];
        foreach (self::scenes() as $scene => $about) {
            foreach ($about['cuts'] as $cut) {
                if ($words === '' || mb_stripos("{$scene} {$about['ar']} {$about['en']}", $words) !== false) {
                    $shelf[] = self::described(scene: $scene, cut: $cut, label: $about[$inArabic ? 'ar' : 'en']);
                }
            }
        }

        return $shelf;
    }

    /** @return array{address: string, path: string, label: string}|null the picture behind an id of the shelf */
    public static function find(mixed $id, bool $inArabic): ?array
    {
        if (!is_string($id) || preg_match('/^' . self::PREFIX . '([a-z_]+)-([a-z]+)$/D', $id, $said) !== 1 || !in_array($said[2], self::scenes()[$said[1]]['cuts'] ?? [], true)) {
            return null;
        }

        return ['address' => self::address(scene: $said[1], cut: $said[2]), 'path' => self::path(scene: $said[1], cut: $said[2]), 'label' => self::SCENES[$said[1]][$inArabic ? 'ar' : 'en']];
    }

    /** The part of the address that is the same on every host. */
    public static function path(string $scene, string $cut): string
    {
        return self::FOLDER . "{$scene}-{$cut}-" . implode('x', self::CUTS[$cut]['size']) . '.webp';
    }

    public static function file(string $address): string
    {
        return public_path(self::FOLDER . basename($address));
    }

    /** @return array<string, mixed> */
    private static function described(string $scene, string $cut, string $label): array
    {
        [$width, $height] = self::CUTS[$cut]['size'];

        return [
            'id' => self::PREFIX . "{$scene}-{$cut}", 'url' => self::address(scene: $scene, cut: $cut), 'label' => $label, 'size' => '', 'type' => 'WEBP',
            'width' => $width, 'height' => $height, 'canCrop' => false, 'isReady' => true, 'isDemo' => true,
        ];
    }
}
