<?php

namespace App\Services\Profiles\Members;

use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Models\Translation;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSettingWords;
use Illuminate\Support\Collection;

/** What a request changes on a page, one beside the other: as it stands now and as it would be. What stays the same is left out. */
class PageChanges
{
    public function __construct(private readonly PageAsItWouldBe $page, private readonly ProfileSettings $settings)
    {
    }

    /**
     * @param array<string, mixed> $content
     * @return array{words: list<array<string, ?string>>, pictures: list<array<string, ?string>>, look: list<array<string, string>>, goods: list<array<string, mixed>>}
     */
    public function of(PublicProfile $profile, array $content): array
    {
        $now = $this->page->of($profile, []);
        $then = $this->page->of($profile, $content);

        return [
            'words' => isset($content['words']) ? $this->words($now, $then) : [],
            'pictures' => $this->pictures($now, $then, array_keys($content['pictures'] ?? [])),
            'look' => isset($content['look']) ? $this->look($profile, $this->page->lookOf($profile), $content['look']) : [],
            'goods' => isset($content['goods']) ? $this->goods($this->page->listsOf($profile, []), $this->page->listsOf($profile, $content)) : [],
        ];
    }

    /** @return list<array{language: string, field: string, now: ?string, then: ?string}> */
    private function words(PublicProfile $now, PublicProfile $then): array
    {
        $changes = [];
        foreach (ProfileForm::languages() as $language) {
            foreach (['name' => translate('name'), 'headline' => translate('the_short_line'), 'about' => translate('the_words_about_them')] as $field => $label) {
                [$before, $after] = [self::written($now, $field, $language), self::written($then, $field, $language)];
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
                'title' => $list->heading(), 'was' => $was?->heading(), 'intro' => $list->said('intro'), 'is_shown' => $list->is_shown, 'state' => $was === null ? 'new' : (self::told($was) === self::told($list) ? 'same' : 'changed'),
                'products' => $list->products->map(static fn (Product $product): array => ['product' => $product, 'is_new' => !$had->has($product->id), 'said' => $had->get($product->id)?->pivot->says])->all(),
                'gone' => $had->diffKeys($list->products->keyBy('id'))->values()->all(),
            ];
        })->reject(static fn (array $list): bool => $list['state'] === 'same');

        return $changes->concat($now->whereNotIn('id', $then->pluck('id'))->map(static fn (ProfileCollection $list): array => [
            'title' => $list->heading(), 'was' => $list->heading(), 'intro' => null, 'is_shown' => false, 'state' => 'gone', 'products' => [], 'gone' => $list->products->all(),
        ]))->values()->all();
    }

    private static function told(ProfileCollection $list): string
    {
        return json_encode([
            $list->only(['kind', 'is_shown', 'title', 'intro']),
            $list->translations->sortBy(static fn (Translation $line): string => "$line->locale.$line->key")->map->only(['locale', 'key', 'value'])->values(),
            $list->products->map(static fn (Product $product): array => [$product->id, $product->pivot->says, $product->pivot->step]),
        ]);
    }

    private static function written(PublicProfile $page, string $field, string $language): ?string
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
