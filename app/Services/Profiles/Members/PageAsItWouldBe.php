<?php

namespace App\Services\Profiles\Members;

use App\Models\Product;
use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\PublicProfile;
use App\Services\Profiles\BesideAProduct;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileProducts;
use App\Services\Profiles\ProfileSheets;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/** A public page with the changes of its person in it, made in memory: for their own forms, for a look at it, and for the administration to compare. Nothing here writes. */
class PageAsItWouldBe
{
    public function __construct(private readonly ProfileSheets $sheets)
    {
    }

    /** @param array<string, mixed> $content of a change request */
    public function of(PublicProfile $profile, array $content): PublicProfile
    {
        $page = PublicProfile::query()->with(['type', 'shop', 'translations'])->findOrFail($profile->id)->sayInstead($content['words'] ?? [], ProfileForm::languages()[0]);
        foreach ($content['pictures'] ?? [] as $place => $picture) {
            $page->forceFill([$place => $picture['name'] ?? null] + ($picture ? [$place . '_storage_type' => $picture['disk']] : []));
        }
        if (isset($content['networks'])) {
            $page->forceFill(['networks' => $content['networks']]);
        }

        return $page;
    }

    /**
     * @param array<string, mixed> $content
     * @return Collection<int, ProfileCollection> the lists of goods, a new one with a number below zero
     */
    public function listsOf(PublicProfile $profile, array $content, bool $isForTheShop = false): Collection
    {
        $rows = collect($content['goods'] ?? $this->goodsOf($profile));
        $wanted = Product::query()->whereKey($rows->flatMap(static fn (array $row): array => array_column($row['products'], 'id'))->unique());
        $goods = ($isForTheShop ? ProfileProducts::onSale($wanted) : $wanted)->get()->keyBy('id');

        return $rows->map(static fn (array $row): ProfileCollection => (new ProfileCollection())
            ->forceFill(Arr::only($row, ['id', 'kind', 'is_shown']) + ['profile_id' => $profile->id])
            ->setRelation('translations', new Rows())
            ->sayInstead($row['words'], ProfileForm::languages()[0])
            ->setRelation('products', (new Rows($row['products']))->filter(static fn (array $line): bool => $goods->has($line['id']))
                ->map(static fn (array $line): Product => (clone $goods[$line['id']])->setRelation('pivot', (new Pivot())->forceFill(Arr::only($line, ['says', 'step', ...BesideAProduct::COLUMNS]))))->values()))->toBase();
    }

    /** @return list<array<string, mixed>> the lists as they stand on the page, in the words of a change request */
    public function goodsOf(PublicProfile $profile): array
    {
        $languages = ProfileForm::languages();

        return $profile->collections()->with(['translations', 'products'])->get()->map(static fn (ProfileCollection $list): array => [
            'id' => $list->id,
            'kind' => $list->kind,
            'is_shown' => $list->is_shown,
            'words' => [$languages[0] => $list->only(['title', 'intro'])]
                + $list->translations->whereIn('locale', $languages)->groupBy('locale')->map(static fn (Collection $lines): array => $lines->pluck('value', 'key')->only(['title', 'intro'])->all())->all(),
            'products' => $list->products->map(static fn (Product $product): array => ['id' => $product->id, 'says' => $product->pivot->says, 'step' => $product->pivot->step] + $product->pivot->only(BesideAProduct::COLUMNS))->all(),
        ])->all();
    }

    /** @return array<string, mixed> the look this page has of its own */
    public function lookOf(PublicProfile $profile): array
    {
        return array_filter($this->sheets->find(scope: 'profile', scopeId: $profile->id)->live, static fn (string $key): bool => str_starts_with($key, 'look.'), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The settings of this page with the look in them that its person asks for, to be looked at and never saved.
     *
     * @param array<string, mixed> $content
     */
    public function sheetOf(PublicProfile $profile, array $content): ProfileSettingSheet
    {
        $sheet = $this->sheets->find(scope: 'profile', scopeId: $profile->id);

        return $sheet->fill(['draft' => isset($content['look']) ? ProfileSheets::inThisLook($sheet->live, $content['look']) : $sheet->live]);
    }

    /** What an approval was looked at with: another word of the person, or another state of the page, gives another mark. */
    public function mark(ProfileChangeRequest $request): string
    {
        $profile = $request->profile()->with('translations')->firstOrFail();

        return hash('sha256', json_encode([
            $request->id, $request->state, $request->content, $profile->only(['name', 'headline', 'about', 'networks', ...ProfileForm::PICTURES]),
            $profile->translations->map->only(['locale', 'key', 'value'])->all(), $this->goodsOf($profile), $this->lookOf($profile),
        ]));
    }

    public static function token(ProfileChangeRequest $request): string
    {
        return ProfileSheets::sign('r' . $request->id);
    }

    public static function openedBy(mixed $token): ?ProfileChangeRequest
    {
        $name = (string) ProfileSheets::signed($token);

        return str_starts_with($name, 'r') ? ProfileChangeRequest::query()->with('profile')->find((int) substr($name, 1)) : null;
    }
}
