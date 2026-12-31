<?php

namespace App\Services\Profiles\Members;

use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Models\Translation;
use App\Services\Profiles\BesideAProduct;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSettingWords;
use App\Services\Profiles\SocialNetworks;
use Illuminate\Support\Collection;

/** What a request changes on a page, one beside the other: as it stands now and as it would be. What stays the same is left out. */
class PageChanges
{
    public function __construct(private readonly PageAsItWouldBe $page, private readonly ProfileSettings $settings, private readonly BesideAProduct $beside)
    {
    }

    /**
     * @param array<string, mixed> $content
     * @return array{words: list<array<string, ?string>>, pictures: list<array<string, ?string>>, look: list<array<string, string>>, networks: list<array{name: string, now: ?string, then: ?string}>, goods: list<array<string, mixed>>}
     */
    public function of(PublicProfile $profile, array $content): array
    {
        $now = $this->page->of($profile, []);
        $then = $this->page->of($profile, $content);

        return [
            'words' => isset($content['words']) ? self::words($now, $then, ['name' => translate('name'), 'headline' => translate('the_short_line'), 'about' => translate('the_words_about_them')]) : [],
            'pictures' => $this->pictures($now, $then, array_keys($content['pictures'] ?? [])),
            'look' => isset($content['look']) ? $this->look($profile, $this->page->lookOf($profile), $content['look']) : [],
            'networks' => isset($content['networks']) ? self::networks($now->networks ?? [], $then->networks ?? []) : [],
            'goods' => isset($content['goods']) ? $this->goods($this->page->listsOf($profile, []), $this->page->listsOf($profile, $content)) : [],
        ];
    }

    /**
     * @param array<string, string> $fields field => what it is called
     * @return list<array{language: string, field: string, now: ?string, then: ?string}>
     */
    private static function words(PublicProfile|ProfileCollection|null $now, PublicProfile|ProfileCollection $then, array $fields): array
    {
        $changes = [];
        foreach (ProfileForm::languages() as $language) {
            foreach ($fields as $field => $label) {
                [$before, $after] = [$now === null ? null : self::written($now, $field, $language), self::written($then, $field, $language)];
                if ($before !== $after) {
                    $changes[] = ['language' => $language, 'field' => $label, 'now' => $before, 'then' => $after];
                }
            }
        }

        return $changes;
    }

    /**
     * @param list<string> $places
     * @return list<array{place: string, label: string, now: ?string, then: ?string}>
     */
    private function pictures(PublicProfile $now, PublicProfile $then, array $places): array
    {
        return array_map(static fn (string $place): array => [
            'place' => $place,
            'label' => $place === 'avatar' ? translate('picture_of_the_card') : translate('wide_picture'),
            'now' => self::address($now, $place),
            'then' => self::address($then, $place),
        ], $places);
    }

    /**
     * @param array<string, mixed> $now
     * @param array<string, mixed> $then
     * @return list<array{name: string, now: string, then: string}>
     */
    private function look(PublicProfile $profile, array $now, array $then): array
    {
        $changes = [];
        foreach (array_keys(array_filter(ProfileSettingRegistry::at('profile'), static fn (array $rule): bool => $rule['group'] === 'look')) as $key) {
            if (($now[$key] ?? null) !== ($then[$key] ?? null)) {
                $above = $this->settings->get($key, typeId: $profile->type_id);
                $changes[] = ['name' => ProfileSettingWords::name($key), 'now' => ProfileSettingWords::answer($key, $now[$key] ?? $above), 'then' => ProfileSettingWords::answer($key, $then[$key] ?? $above)];
            }
        }

        return $changes;
    }

    /**
     * @param array<string, string> $now
     * @param array<string, string> $then
     * @return list<array{name: string, now: ?string, then: ?string}>
     */
    private static function networks(array $now, array $then): array
    {
        $changed = array_filter(ProfileSettingRegistry::NETWORKS, static fn (string $network): bool => ($now[$network] ?? null) !== ($then[$network] ?? null));

        return array_values(array_map(static fn (string $network): array => ['name' => SocialNetworks::called($network), 'now' => $now[$network] ?? null, 'then' => $then[$network] ?? null], $changed));
    }

    /**
     * @param Collection<int, ProfileCollection> $now
     * @param Collection<int, ProfileCollection> $then
     * @return list<array<string, mixed>>
     */
    private function goods(Collection $now, Collection $then): array
    {
        $before = $now->keyBy('id');
        $changes = $then->map(function (ProfileCollection $list) use ($before): array {
            $was = $before->get($list->id);
            $had = $was?->products->keyBy('id') ?? collect();

            return [
                'title' => $list->heading(),
                'state' => $was === null ? 'new' : (self::told($was) === self::told($list) ? 'same' : 'changed'),
                'is_shown' => $list->is_shown,
                'words' => self::words($was, $list, ['title' => translate('title_of_the_list'), 'intro' => translate('a_line_under_the_title')]),
                'products' => $list->products->map(fn (Product $product): array => [
                    'product' => $product,
                    'is_new' => !$had->has($product->id),
                    'says' => self::comment($product),
                    'beside' => $this->beside->of($product),
                    'beside_changed' => $had->has($product->id) && self::besideOf($had[$product->id]) !== self::besideOf($product),
                    'said' => $had->has($product->id) && self::comment($had[$product->id]) !== self::comment($product) ? self::comment($had[$product->id]) : null,
                ])->all(),
                'gone' => $had->diffKeys($list->products->keyBy('id'))->values()->all(),
            ];
        })->reject(static fn (array $list): bool => $list['state'] === 'same');

        return $changes->concat($now->whereNotIn('id', $then->pluck('id'))->map(static fn (ProfileCollection $list): array => [
            'title' => $list->heading(), 'state' => 'gone', 'is_shown' => false, 'words' => [], 'products' => [], 'gone' => $list->products->all(),
        ]))->values()->all();
    }

    private static function told(ProfileCollection $list): string
    {
        return json_encode([
            $list->only(['kind', 'is_shown', 'title', 'intro']),
            $list->translations->sortBy(static fn (Translation $line): string => "$line->locale.$line->key")->map->only(['locale', 'key', 'value'])->values(),
            $list->products->map(static fn (Product $product): array => [$product->id, $product->pivot->says, $product->pivot->step, self::besideOf($product)]),
        ]);
    }

    private static function besideOf(Product $product): ?string
    {
        return $product->pivot->media;
    }

    private static function comment(Product $product): string
    {
        return sideBySide([$product->pivot->step, $product->pivot->says]);
    }

    private static function written(PublicProfile|ProfileCollection $page, string $field, string $language): ?string
    {
        $word = $language === ProfileForm::languages()[0] ? $page->getAttribute($field) : $page->translations->where('locale', $language)->firstWhere('key', $field)?->value;

        return $word === '' ? null : $word;
    }

    private static function address(PublicProfile $page, string $place): ?string
    {
        $stored = $page->getAttribute($place . '_full_url');

        return $page->getAttribute($place) && is_array($stored) && ($stored['status'] ?? 404) === 200 ? $stored['path'] : null;
    }
}
