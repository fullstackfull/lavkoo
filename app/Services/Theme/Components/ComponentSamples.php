<?php

namespace App\Services\Theme\Components;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\FlashDeal;
use App\Models\Product;
use App\Models\ProductCollection;
use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use App\Services\Profiles\ProfileSystem;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Studio\ShippedPictures;
use Illuminate\Http\Request;

/**
 * One component filled in, for looking at it alone: neutral words and pictures of our own, and the shop's own products, brands and categories where it draws
 * them. Nothing here is ever stored or published.
 */
final class ComponentSamples
{
    /** The component a previewed page draws alone, and what is tried on it. */
    public const QUERY = 'component';

    /** Which of the places a component may stand in it is looked at in; the first of them where none is named. */
    public const PLACE = 'component_place';

    public const FOLDER = '/assets/lavkoo/placeholders/';

    private const SAMPLE = 'sample-';

    /** How many arrangements of one component a page draws at most. */
    private const MOST_TRIALS = 120;

    public const PICTURES = ['tall-sage', 'tall-ivory', 'tall-rose', 'tall-forest', 'tall-sand'];

    private const WIDE = ['wide-ivory', 'wide-sage', 'wide-rose', 'wide-forest', 'wide-sand'];

    private const WIDE_IN = ['hero_banner', 'video_banner', 'banner_strip', 'brand_story'];

    private const CARDS = ['banner_mosaic' => 4, 'usp_strip' => 4, 'image_gallery' => 6, 'stories' => 5, 'faq' => 4, 'banner_strip' => 1, 'split_banner' => 1];

    private const IN_A_CONTAINER = ['area', 'text', 'usp', 'usp', 'button', 'area', 'picture'];

    public function __construct(private readonly SectionRegistry $registry)
    {
    }

    /** @param  array<string, mixed>  $section  as section() below makes it */
    public static function isASample(array $section): bool
    {
        return str_starts_with((string) ($section['uuid'] ?? ''), self::SAMPLE);
    }

    public static function picture(string $name): string
    {
        return ShippedPictures::address(path: self::FOLDER . "{$name}.webp");
    }

    /** The sections one zone of a previewed page draws when a component is looked at alone, or null for the page as it is. */
    public function requested(Request $request, string $page): ?array
    {
        $type = $request->query(self::QUERY);
        if (!is_string($type) || !$this->registry->has($type)) {
            return null;
        }
        $zones = $this->registry->types()[$type]['pages'];
        $place = in_array($request->query(self::PLACE), $zones, true) ? $request->query(self::PLACE) : $zones[0];
        if ($page !== $place) {
            return $page === 'home' ? [$this->section(type: 'spacer', settings: ['height' => 260])] : null;
        }
        $tried = is_array($request->query('try')) ? $request->query('try') : [];
        $trials = $this->trialsIn($request->query('trials'));
        if ($trials !== []) {
            return array_map(fn (array $trial, int $position): array => ['id' => -1 - $position] + $this->section(
                type: $type, settings: $trial['settings'] ?? [], ofCards: $trial['cards'] ?? [],
            ), $trials, array_keys($trials));
        }
        $arrangements = $this->arrangementsOf(type: $type, key: $request->query('every'));

        return array_map(fn (array $arrangement): array => $this->section(
            type: $type, settings: $arrangement + $tried, isEmpty: $request->query('state') === 'empty', isLong: $request->query('state') === 'long',
        ), $arrangements);
    }

    /** @return array<int, array{settings?: array<string, mixed>, cards?: array<string, array<string, mixed>>}> what the acceptance run lays side by side to compare */
    private function trialsIn(mixed $written): array
    {
        $trials = is_string($written) ? json_decode($written, associative: true, depth: 5) : null;

        return is_array($trials) ? array_slice(array_values(array_filter($trials, is_array(...))), 0, self::MOST_TRIALS) : [];
    }

    /** @return array<int, array<string, string>> one set of settings per choice of the select that is asked for in all its choices */
    private function arrangementsOf(string $type, mixed $key): array
    {
        $field = is_string($key) ? $this->registry->schemaFor($type)[$key] ?? null : null;

        return ($field['type'] ?? null) === 'select' ? array_map(static fn (string $choice): array => [$key => $choice], array_values($field['options'])) : [[]];
    }

    /**
     * @param  array<string, mixed>  $settings  tried on the sample, held to the component's own rules like any stored value
     * @param  array<string, array<string, mixed>>  $ofCards  tried on the cards of a kind, held to theirs
     * @return array<string, mixed>
     */
    public function section(string $type, array $settings = [], bool $isEmpty = false, bool $isLong = false, array $ofCards = []): array
    {
        return [
            'id' => null, 'uuid' => self::SAMPLE . $type, 'type' => $type, 'is_visible' => true,
            'starts_at' => null, 'ends_at' => null, 'platforms' => null, 'audience' => null, 'channels' => null,
            'settings' => $this->registry->normalizeSettings($type, array_replace(
                $isEmpty ? [] : $this->filled(type: $type, schema: $this->registry->ownSchemaFor($type), position: 0, isLong: $isLong),
                $this->registry->withinBounds(schema: $this->registry->schemaFor($type), settings: $settings),
            )),
            'blocks' => $isEmpty ? [] : $this->cards(type: $type, isLong: $isLong, tried: $ofCards),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $tried
     * @return array<int, array<string, mixed>>
     */
    public function cards(string $type, bool $isLong = false, array $tried = []): array
    {
        $kinds = $this->registry->blockTypesFor($type);
        if ($kinds === []) {
            return [];
        }
        $kinds = $type === ContainerAreas::SECTION ? self::IN_A_CONTAINER : $kinds;
        $kinds = count($kinds) > 1 ? $kinds : array_fill(0, self::CARDS[$type] ?? 3, reset($kinds));

        return array_map(fn (string $kind, int $position): array => [
            'id' => null, 'type' => $kind,
            'settings' => $this->registry->normalizeBlockSettings($kind, array_replace(
                $this->filled(type: $type, schema: $this->registry->blockSchemaFor($kind), position: $position, isLong: $isLong),
                $this->registry->withinBounds(schema: $this->registry->blockSchemaFor($kind), settings: (array) ($tried[$kind] ?? [])),
            )),
        ], array_values($kinds), array_keys(array_values($kinds)));
    }

    /**
     * @param  array<string, array<string, mixed>>  $schema
     * @return array<string, mixed>
     */
    private function filled(string $type, array $schema, int $position, bool $isLong): array
    {
        $values = [];

        foreach ($schema as $key => $field) {
            $value = match ($field['type']) {
                'text', 'textarea' => $this->words(key: $key, position: $position, isLong: $isLong),
                'richtext' => '<h3>' . e(translate('sample_title')) . '</h3><p>' . e(translate($isLong ? 'sample_long_text' : 'sample_text')) . '</p>',
                'image' => in_array($key, ['image', 'after'], true) ? self::picture($this->pictureFor(type: $type, position: $key === 'after' ? $position + 1 : $position)) : null,
                'link' => in_array($key, ['facebook', 'instagram', 'tiktok', 'youtube', 'x', 'google_play', 'app_store'], true) ? null : route('products'),
                'resource' => $this->pick(resource: $field['resource'] ?? null, position: $position, isMultiple: !empty($field['multiple'])),
                'datetime' => $key === 'starts_on' ? null : now()->addDays([3, 1, 2][$position % 3])->format('Y-m-d\TH:i'),
                'focal' => $key === 'point' ? [30, 52, 70][$position % 3] . ',' . [40, 68, 55][$position % 3] : null,
                default => null,
            };

            if ($value !== null && $value !== '') {
                $values[$key] = $value;
            }
        }

        return $type === 'banner_mosaic' && $position === 0 ? ['span' => 'large'] + $values : $values;
    }

    private function words(string $key, int $position, bool $isLong): ?string
    {
        return match (true) {
            $key === 'eyebrow' => translate('sample_eyebrow'),
            $key === 'subject' => translate($position % 2 === 0 ? 'sample_eyebrow' : 'sample_title'),
            in_array($key, ['title', 'question', 'label', 'text', 'name', 'role'], true) => $isLong ? translate('sample_long_title') : [translate('sample_title'), translate('sample_title_two'), translate('sample_title_three')][$position % 3],
            in_array($key, ['subtitle', 'body', 'answer', 'content', 'description', 'words'], true) => translate($isLong ? 'sample_long_text' : 'sample_text'),
            $key === 'button_text' => translate('discover'),
            in_array($key, ['image_alt', 'badge', 'over_text'], true) => translate('sample_title'),
            $key === 'value' => (string) (120 * ($position + 1)),
            default => null,
        };
    }

    private function pictureFor(string $type, int $position): string
    {
        $pictures = in_array($type, self::WIDE_IN, true) ? self::WIDE : self::PICTURES;

        return $pictures[$position % count($pictures)];
    }

    private function pick(?string $resource, int $position, bool $isMultiple): ?string
    {
        if ($resource === 'profile' && !app(ProfileSystem::class)->isShownOn('web')) {
            return null;
        }
        $query = match ($resource) {
            'profile' => PublicProfile::query()->shown(),
            'product', null => Product::active(),
            'category' => Category::query()->where('position', 0)->whereIn('id', Product::active()->select('category_id'))->orderBy('priority'),
            'brand' => Brand::query()->where('status', 1)->whereIn('id', Product::active()->select('brand_id')),
            'shop' => Shop::query()->whereIn('seller_id', Product::active()->where('added_by', 'seller')->select('user_id')),
            'flash_deal' => FlashDeal::query()->where(['deal_type' => 'flash_deal', 'status' => 1]),
            'product_collection' => ProductCollection::query(),
            default => Banner::query()->whereRaw('0 = 1'),
        };
        $ids = $query->limit($isMultiple ? 4 : $position + 1)->pluck('id')->all();

        return $ids === [] ? null : (string) ($isMultiple ? implode(',', $ids) : end($ids));
    }
}
