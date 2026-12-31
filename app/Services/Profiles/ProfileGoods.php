<?php

namespace App\Services\Profiles;

use App\Models\Product;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\PublicProfile;
use App\Services\AuditLogger;
use App\Services\Catalog\ProductCodeScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Writes the lists of goods somebody recommends: which products, in which order, and what is said beside each. No price, stock or product is written. */
class ProfileGoods
{
    public const MOST_IN_A_LIST = 200;

    private const MOST_TO_BEGIN_WITH = 12;

    public function __construct(private readonly AuditLogger $audit, private readonly ProductCodeScope $codes, private readonly BesideAProduct $beside, private readonly ProfileSettings $settings)
    {
    }

    /** @param array<string, mixed> $sent */
    public function write(PublicProfile $profile, array $sent, ?ProfileCollection $list = null): ProfileCollection
    {
        $languages = ProfileForm::languages();
        $words = array_map(static fn (array $one): array => ProfileForm::texts($one, ['title', 'intro']), $sent['words'] ?? []);

        return DB::transaction(function () use ($profile, $sent, $list, $languages, $words): ProfileCollection {
            $stood = self::beside($list);
            $before = $stood === null ? null : array_keys($stood);
            $list ??= new ProfileCollection(['profile_id' => $profile->id, 'sort' => $profile->collections()->max('sort') + 1]);
            $list->fill(['kind' => $sent['kind'], 'is_shown' => (bool) ($sent['is_shown'] ?? false)] + (isset($sent['sort']) ? ['sort' => (int) $sent['sort']] : []) + ($words[$languages[0]] ?? []))->save();
            $list->writeTranslations(Arr::only($words, array_slice($languages, 1)));

            $lines = [];
            $known = Product::query()->whereIn('id', array_column($sent['products'] ?? [], 'id'))->pluck('id')->flip();
            foreach (array_values($sent['products'] ?? []) as $place => $line) {
                if ($known->has((int) $line['id'])) {
                    $lines[(int) $line['id']] = ['sort' => $place, 'says' => self::word($line['says'] ?? null), 'step' => self::word($line['step'] ?? null)]
                        + (array_key_exists('media', $line) ? Arr::only($line, BesideAProduct::COLUMNS) : $this->beside->written(line: $line, now: $stood[(int) $line['id']] ?? []));
                }
            }
            $list->products()->sync($lines);
            $this->beside->letGo($stood ?? []);
            $this->audit->recordOrFail(action: 'profile.goods_written', subject: $profile, before: ['list' => $list->id, 'products' => $before], after: ['list' => $list->id, 'products' => array_keys($lines)]);

            return $list;
        });
    }

    public function remove(ProfileCollection $list): void
    {
        DB::transaction(function () use ($list): void {
            $this->beside->letGo(self::beside($list));
            $this->audit->recordOrFail(action: 'profile.goods_removed', subject: $list->profile, before: ['list' => $list->id, 'title' => $list->title, 'products' => $list->products()->pluck('products.id')->all()], after: []);
            $list->translations()->delete();
            $list->delete();
        });
    }

    /** @return Collection<int, Product> goods on sale whose name or code holds these words */
    public function find(string $words): Collection
    {
        $like = '%' . addcslashes($words, '%_\\') . '%';

        return Product::query()->active()->where(static fn (Builder $either) => $either->where('name', 'like', $like)->orWhere('code', 'like', $like)
            ->orWhereHas('translations', static fn (Builder $said) => $said->where('key', 'name')->where('value', 'like', $like)))
            ->orderByDesc('id')->limit(12)->get();
    }

    /** @return Collection<int, Product> what is on sale of a whole category (those beneath it too) or of a brand, or of both together, the newest first and no more than a list holds */
    public function ofAGroup(int $category, int $brand): Collection
    {
        if (!$this->mayTakeAGroup() || ($category === 0 && $brand === 0)) {
            return collect();
        }

        return Product::query()->active()->when($brand, static fn (Builder $goods, int $id) => $goods->where('brand_id', $id))
            ->when($category, static fn (Builder $goods, int $id) => $goods->where(static fn (Builder $either) => $either->where('category_id', $id)->orWhere('sub_category_id', $id)->orWhere('sub_sub_category_id', $id)))
            ->orderByDesc('id')->limit(self::MOST_IN_A_LIST)->get();
    }

    public function mayTakeAGroup(): bool
    {
        return (bool) $this->settings->get('content.whole_groups');
    }

    /**
     * The same goods as the lists to pick from name them: by words, or a whole category or brand.
     *
     * @return list<array{id: int, name: string, picture: string}> nothing for no words
     */
    public function toPickFrom(string $words, int $category = 0, int $brand = 0): array
    {
        $words = mb_substr(trim($words), 0, 80);

        return ($words === '' ? $this->ofAGroup(category: $category, brand: $brand) : $this->find($words))->map(fn (Product $product): array => [
            'id' => $product->id,
            'name' => $this->labelOf(product: $product),
            'picture' => getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product'),
        ])->all();
    }

    /**
     * Products an address asks to open a new list with. Nothing of it is kept before somebody saves the list.
     *
     * @return Collection<int, Product> those that are on sale, in the order they are asked for
     */
    public function toBeginWith(string $asked): Collection
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map(intval(...), explode(',', $asked)), static fn (int $id): bool => $id > 0))), 0, self::MOST_TO_BEGIN_WITH);
        $goods = $ids === [] ? collect() : Product::query()->active()->whereKey($ids)->get()->keyBy('id');

        return collect($ids)->map(static fn (int $id): ?Product => $goods->get($id)?->setRelation('pivot', (new Pivot())->forceFill(['says' => null, 'step' => null])))->filter()->values();
    }

    /** What the list to pick from calls a product: its name, and its country where two countries can sell one code. */
    public function labelOf(Product $product): string
    {
        return $product->nameForItsReader() . $this->codes->countryTag(product: $product);
    }

    /** @return array<int, array<string, ?string>>|null product => what stands beside it in this list, null for a list that is not kept yet */
    private static function beside(?ProfileCollection $list): ?array
    {
        return $list?->products()->get()->mapWithKeys(static fn (Product $product): array => [$product->id => $product->pivot->only(BesideAProduct::COLUMNS)])->all();
    }

    private static function word(?string $word): ?string
    {
        return trim(strip_tags((string) $word)) ?: null;
    }
}
