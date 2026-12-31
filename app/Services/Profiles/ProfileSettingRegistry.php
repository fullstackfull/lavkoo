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

    /** The social networks an address may lead to; the hosts of each are written in `SocialNetworks`. */
    public const NETWORKS = ['instagram', 'tiktok', 'snapchat', 'youtube', 'x', 'facebook', 'threads', 'telegram', 'whatsapp', 'pinterest', 'linkedin'];

    /** What only a small shop of somebody wears. */
    public const WORN_IN_A_STOREFRONT = ['look.colours', 'look.letters'];

    /** What turns the profiles or the way in on and off. Only the master role changes these. */
    public const SWITCHES = ['system', 'door', 'networks', 'following', 'beside', 'links', 'compare', 'trending', 'carry', 'letters', 'open_app', 'quiet', 'steps', 'advice', self::COMMISSION];

    /** What people earn. It is written on a page of its own, by {@see Commission\CommissionStage} alone, and never by a draft, a plan or an earlier state of the settings. */
    public const COMMISSION = 'commission';

    /** What one country may say otherwise: what its customers see. The rest is asked for where no country is known. */
    private const OF_A_COUNTRY = ['system', 'networks', 'following', 'directory', 'show', 'content', 'storefront', 'look', 'limits'];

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
        'door.apply' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'door'],
        'door.words' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => 'door'],
        'door.pictures' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => 'door'],
        'door.look' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => 'door'],
        'door.goods' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => 'door'],
        'door.networks' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => 'door'],

        // Their accounts on social networks. What a member writes waits for a yes, unless the shop says it need not.
        'networks.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'networks'],
        'networks.approved' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => 'networks'],
        'networks.which' => ['type' => 'multi_choice', 'default' => self::NETWORKS, 'choices' => self::NETWORKS, 'scopes' => ['store'], 'group' => 'networks'],

        // Customers follow them. It is a list and no permission: following somebody sends nothing.
        'following.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'following'],

        // A picture or a film beside a product of a list. It waits for a yes with the list it stands in.
        'beside.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'beside'],
        'beside.what' => ['type' => 'multi_choice', 'default' => BesideAProduct::KINDS, 'choices' => BesideAProduct::KINDS, 'scopes' => ['store'], 'group' => 'beside'],

        // What they share and which orders are credited to them. Nothing of it is a payment.
        'links.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'links'],
        'links.coupons' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'links'],
        'links.seen' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'links'],
        'links.made' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'links'],
        'links.days' => ['type' => 'int', 'default' => 30, 'min' => 1, 'max' => 90, 'scopes' => ['store'], 'group' => 'links'],
        'links.wins' => ['type' => 'choice', 'default' => 'code', 'choices' => ['code', 'link'], 'scopes' => ['store'], 'group' => 'links'],
        'links.several' => ['type' => 'choice', 'default' => 'last', 'choices' => ['last', 'first', 'shared'], 'scopes' => ['store'], 'group' => 'links'],
        'links.share_of_the_first' => ['type' => 'int', 'default' => 50, 'min' => 1, 'max' => 99, 'scopes' => ['store'], 'group' => 'links'],
        'links.enter_code' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'links'],
        'links.least' => ['type' => 'int', 'default' => 5, 'min' => 5, 'max' => 50, 'scopes' => ['store'], 'group' => 'links'],

        // The people of the shop beside each other, for the administration.
        'compare.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'compare'],

        // Who and what is asked for most, out of the counted figures alone. Below the number nobody is named.
        'trending.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'trending'],
        'trending.by' => ['type' => 'choice', 'default' => ProfileTrends::BY_ORDERS, 'choices' => [ProfileTrends::BY_ORDERS, ProfileTrends::BY_OPENINGS], 'scopes' => ['store'], 'group' => 'trending'],
        'trending.days' => ['type' => 'int', 'default' => 30, 'min' => 7, 'max' => 90, 'scopes' => ['store'], 'group' => 'trending'],
        'trending.least' => ['type' => 'int', 'default' => 10, 'min' => 5, 'max' => 10000, 'scopes' => ['store'], 'group' => 'trending'],

        // Letters to whoever looks after a page, about that page alone. Each kind is a switch of its own.
        'letters.accepted' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'letters'],
        'letters.stopped' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'letters'],
        'letters.approved' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'letters'],
        'letters.refused' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'letters'],
        'letters.figures' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'letters'],
        'letters.paid' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'letters'],

        // What a page must have beside a name before customers see it. A page that is shown already is not hidden by it.
        'filled.which' => ['type' => 'multi_choice', 'default' => [], 'choices' => ProfileFilled::EVERY, 'scopes' => ['store', 'type'], 'group' => 'filled'],

        // The words before the addresses of the pages stand among those that open the app of the customers. For an app that knows them.
        'open_app.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'open_app'],

        // Pages nothing happened on for so long are proposed to be hidden. By themselves they go only where the shop says that too.
        'quiet.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'quiet'],
        'quiet.days' => ['type' => 'int', 'default' => 180, 'min' => 30, 'max' => 730, 'scopes' => ['store'], 'group' => 'quiet'],
        'quiet.by_itself' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'quiet'],

        // A page may say other words and show another picture to search engines and to whoever is sent its address.
        'search.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'search'],

        // A page of its own for what one country and one theme say otherwise. What was written there holds until it is taken away.
        'steps.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'steps'],

        // These settings as a file, out of this shop and into another. It holds no person, and nothing changes before somebody has seen what would.
        'carry.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'carry'],

        // What the figures suggest. Everything is counted here; only the last lets a provider of texts put it into a few sentences, when somebody asks for them.
        'advice.on' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'advice'],
        'advice.seen' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'advice'],
        'advice.worded' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'advice'],

        // What they earn by it. The first two hold the moment they were turned on, because no order of before is ever figured. The shop itself pays nobody.
        'commission.trial' => ['type' => 'moment', 'default' => null, 'scopes' => ['store'], 'group' => self::COMMISSION],
        'commission.real' => ['type' => 'moment', 'default' => null, 'scopes' => ['store'], 'group' => self::COMMISSION],
        'commission.seen' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => self::COMMISSION],
        'commission.hold' => ['type' => 'int', 'default' => 14, 'min' => 0, 'max' => 120, 'scopes' => ['store'], 'group' => self::COMMISSION],
        'commission.own_goods' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => self::COMMISSION],
        'commission.less_invitation' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store'], 'group' => self::COMMISSION],
        'commission.notes' => ['type' => 'notes', 'default' => ['IQD' => 250.0, 'SYP' => 100.0], 'scopes' => ['store'], 'group' => self::COMMISSION],

        'directory.order' => ['type' => 'choice', 'default' => 'manual', 'choices' => ['manual', 'newest', 'name', ...ProfileTrends::ORDERS], 'scopes' => ['store', 'type'], 'group' => 'directory'],
        'directory.per_page' => ['type' => 'int', 'default' => 24, 'min' => 6, 'max' => 60, 'scopes' => ['store', 'type'], 'group' => 'directory'],
        'directory.endless' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store', 'type'], 'group' => 'directory'],
        'directory.followers' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store', 'type', 'profile'], 'group' => 'directory'],

        'show.type' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],
        'show.headline' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],
        'show.count' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],
        'show.about' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],
        'show.networks' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],
        'show.networks_on_card' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],
        'show.alike' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store', 'type'], 'group' => 'show'],
        'show.alike_most' => ['type' => 'int', 'default' => 4, 'min' => 2, 'max' => 12, 'scopes' => ['store', 'type'], 'group' => 'show'],
        'show.share' => ['type' => 'toggle', 'default' => true, 'scopes' => ['store', 'type', 'profile'], 'group' => 'show'],

        'content.products_max' => ['type' => 'int', 'default' => 60, 'min' => 1, 'max' => 200, 'scopes' => ['store', 'type', 'profile'], 'group' => 'content'],
        'content.whole_groups' => ['type' => 'toggle', 'default' => false, 'scopes' => ['store'], 'group' => 'content'],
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

    /** @return array<string, array<string, mixed>> */
    public static function ofACountry(): array
    {
        return array_filter(self::at('store'), static fn (array $rule): bool => in_array($rule['group'], self::OF_A_COUNTRY, true));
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

        return self::withThese(values: $values, live: $live, keys: $switches);
    }

    /**
     * The values as they may be put in force by the settings of the profiles: what people earn stays as it stands now.
     *
     * @param array<array-key, mixed> $values
     * @param array<string, mixed> $live
     * @return array<array-key, mixed>
     */
    public static function withTheCommissionOf(array $values, array $live): array
    {
        return self::withThese(values: $values, live: $live, keys: self::ofTheCommission());
    }

    /** @return array<string, array<string, mixed>> */
    public static function ofTheCommission(): array
    {
        return array_filter(self::KEYS, static fn (array $rule): bool => $rule['group'] === self::COMMISSION);
    }

    private static function withThese(array $values, array $live, array $keys): array
    {
        return array_diff_key($values, $keys) + array_intersect_key($live, $keys);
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
            'moment' => is_string($value) && strtotime($value) !== false ? $value : null,
            'notes' => is_array($value) ? self::notes($value) : null,
        };
    }

    /**
     * The smallest note or coin of each currency that somebody can be paid with.
     *
     * @param array<array-key, mixed> $notes
     * @return array<string, float>
     */
    private static function notes(array $notes): array
    {
        $notes = array_filter($notes, static fn (mixed $note, int|string $code): bool => preg_match('/^[A-Z]{3}$/D', (string) $code) === 1 && is_numeric($note) && $note > 0, ARRAY_FILTER_USE_BOTH);
        ksort($notes);

        return array_map(floatval(...), $notes);
    }
}
