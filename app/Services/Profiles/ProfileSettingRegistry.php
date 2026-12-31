<?php

namespace App\Services\Profiles;

/**
 * Every setting of the public profiles, declared once: its kind, its shipped value, its bounds and the steps that may say otherwise. A key that is not here
 * is never stored and never read. The shipped values switch nothing on.
 */
final class ProfileSettingRegistry
{
    /** The steps, from the widest to the narrowest. */
    public const SCOPES = ['store', 'theme', 'type', 'profile'];

    public const CARDS = [
        'store_logo', 'influencer_portrait', 'circular_story', 'full_cover', 'luxury_creator', 'minimal',
        'product_showcase', 'video_profile', 'horizontal_compact', 'editorial', 'expandable', 'featured_campaign',
    ];

    /** The colours a small shop of somebody may wear; the first is the look of the shop itself. What is made of each is written in `StorefrontLook`. */
    public const COLOURS = ['shop', 'rose', 'plum', 'sea', 'clay', 'olive', 'night'];

    /** The letters it may be written in: one house of letters, lighter or stronger. */
    public const LETTERS = ['shop', 'fine', 'strong'];

    /** What only a small shop of somebody wears. */
    public const WORN_IN_A_STOREFRONT = ['look.colours', 'look.letters'];

    /** What turns the profiles or the way in on and off. Only the master role changes these. */
    public const SWITCHES = ['system', 'door', 'links'];

    private const EVERY_STEP = self::SCOPES;

    /** @var array<string, array{type: string, default: mixed, scopes: list<string>, group: string, min?: int, max?: int, choices?: list<string>}> */
    private const KEYS = [
        'system.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'system'],
        'system.web' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'system'],
        'system.app' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'system'],
        'system.storefronts' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'system'],

        // The way in for a person who looks after the own page, and the most any of them may change there, whatever is written beside their name.
        'door.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'door'],
        'door.applications' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'door'],
        'door.words' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => 'door'],
        'door.pictures' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => 'door'],
        'door.look' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => 'door'],
        'door.goods' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => 'door'],

        // What they share and which orders are credited to them. Nothing of it is a payment.
        'links.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'links'],
        'links.coupons' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'links'],
        'links.seen' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'links'],
        'links.made' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'links'],
        'links.days' => ['type' => 'int', 'default' => 30, 'min' => 1, 'max' => 90, 'scopes' => ['store'], 'group' => 'links'],
        'links.wins' => ['type' => 'choice', 'default' => 'code', 'choices' => ['code', 'link'], 'scopes' => ['store'], 'group' => 'links'],
        'links.several' => ['type' => 'choice', 'default' => 'last', 'choices' => ['last', 'first'], 'scopes' => ['store'], 'group' => 'links'],
        'links.least' => ['type' => 'int', 'default' => 5, 'min' => 5, 'max' => 50, 'scopes' => ['store'], 'group' => 'links'],

        'directory.order' => ['type' => 'choice', 'default' => 'manual', 'choices' => ['manual', 'newest', 'name'], 'scopes' => ['store', 'type'], 'group' => 'directory'],
        'directory.per_page' => ['type' => 'int', 'default' => 24, 'min' => 6, 'max' => 60, 'scopes' => ['store', 'type'], 'group' => 'directory'],
        'directory.followers' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store', 'type', 'profile'], 'group' => 'directory'],

        'show.type' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],
        'show.headline' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],
        'show.count' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],
        'show.about' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],
        'show.share' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],

        'content.products_max' => ['type' => 'int', 'default' => 60, 'min' => 1, 'max' => 200, 'scopes' => ['store', 'type', 'profile'], 'group' => 'content'],
        'content.chosen_by' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store', 'type', 'profile'], 'group' => 'content'],

        // The page of somebody as a small shop of its own. It opens where both this and `system.storefronts` say so.
        'storefront.open' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store', 'type', 'profile'], 'group' => 'storefront'],
        'storefront.way_back' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'storefront'],

        'look.card' => ['type' => 'choice', 'default' => 'influencer_portrait', 'choices' => self::CARDS, 'scopes' => self::EVERY_STEP, 'group' => 'look'],
        'look.shape' => ['type' => 'choice', 'default' => 'arch', 'choices' => ['arch', 'round', 'soft', 'square', 'cut'], 'scopes' => self::EVERY_STEP, 'group' => 'look'],
        'look.ground' => ['type' => 'choice', 'default' => 'none', 'choices' => ['none', 'surface', 'tint', 'lamp', 'evening', 'gradient'], 'scopes' => self::EVERY_STEP, 'group' => 'look'],
        'look.align' => ['type' => 'choice', 'default' => 'start', 'choices' => ['start', 'centre'], 'scopes' => self::EVERY_STEP, 'group' => 'look'],
        'look.name_size' => ['type' => 'int', 'default' => 100, 'min' => 85, 'max' => 125, 'scopes' => self::EVERY_STEP, 'group' => 'look'],
        'look.colours' => ['type' => 'choice', 'default' => 'shop', 'choices' => self::COLOURS, 'scopes' => self::EVERY_STEP, 'group' => 'look'],
        'look.letters' => ['type' => 'choice', 'default' => 'shop', 'choices' => self::LETTERS, 'scopes' => self::EVERY_STEP, 'group' => 'look'],

        // What the shop allows the steps below it. Read last, so nothing written further down passes it.
        'limits.cards' => ['type' => 'multi_choice', 'default' => self::CARDS, 'choices' => self::CARDS, 'scopes' => ['store'], 'group' => 'limits'],
        'limits.colours' => ['type' => 'multi_choice', 'default' => self::COLOURS, 'choices' => self::COLOURS, 'scopes' => ['store'], 'group' => 'limits'],
        'limits.letters' => ['type' => 'multi_choice', 'default' => self::LETTERS, 'choices' => self::LETTERS, 'scopes' => ['store'], 'group' => 'limits'],
        'limits.products_max' => ['type' => 'int', 'default' => 200, 'min' => 1, 'max' => 200, 'scopes' => ['store'], 'group' => 'limits'],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::KEYS;
    }

    /** @return array<string, mixed> */
    public static function of(string $key): array
    {
        return self::KEYS[$key] ?? throw new \InvalidArgumentException('Unknown setting of the profiles: ' . $key);
    }

    /** @return array<string, array<string, mixed>> what a step may say, key => rule */
    public static function at(string $scope): array
    {
        return array_filter(self::KEYS, static fn (array $rule): bool => in_array($scope, $rule['scopes'], true));
    }

    /**
     * What somebody without the master role may write: their values, with every switch as it stands now.
     *
     * @param array<array-key, mixed> $values
     * @param array<string, mixed> $live
     * @return array<array-key, mixed>
     */
    public static function withTheSwitchesOf(array $values, array $live): array
    {
        $switches = array_filter(self::KEYS, static fn (array $rule): bool => in_array($rule['group'], self::SWITCHES, true));

        return array_diff_key($values, $switches) + array_intersect_key($live, $switches);
    }

    /**
     * The values of a sheet that may stand in it: known keys, at a step that may set them, inside their bounds. What is refused is left out, and an empty answer
     * takes the key away, which gives it back to the step above.
     *
     * @param array<array-key, mixed> $values
     * @return array<string, mixed>
     */
    public static function clean(array $values, string $scope): array
    {
        $kept = [];
        foreach (self::KEYS as $key => $rule) {
            if (array_key_exists($key, $values) && in_array($scope, $rule['scopes'], true)) {
                $value = self::cast(value: $values[$key], rule: $rule);
                if ($value !== null) {
                    $kept[$key] = $value;
                }
            }
        }

        return $kept;
    }

    /** @param array<string, mixed> $rule */
    private static function cast(mixed $value, array $rule): mixed
    {
        return match ($rule['type']) {
            'toggle' => is_scalar($value) && $value !== '' ? filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) : null,
            'int' => is_numeric($value) ? max($rule['min'], min($rule['max'], (int) $value)) : null,
            'choice' => in_array($value, $rule['choices'], true) ? $value : null,
            'multi_choice' => is_array($value) ? (array_values(array_intersect($rule['choices'], array_filter($value, is_string(...)))) ?: null) : null,
        };
    }
}
