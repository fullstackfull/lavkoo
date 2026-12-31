<?php

namespace App\Services\Marketplace\ProductReview;

use App\Models\Brand;
use App\Models\Category;
use App\Models\ProductChange;
use App\Traits\StorageTrait;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** What the administration reads: the changes that wait, and one of them beside the product it would change. */
class TheChangeBesideTheProduct
{
    use StorageTrait;

    private const PER_PAGE = 20;

    public function __construct(private readonly PartsOfAProduct $parts, private readonly ProductChangeReview $review)
    {
    }

    /** @return array{changes: ?LengthAwarePaginator, state: string, waiting: int} the oldest that waits first, and what was answered last first */
    public function queue(?string $state): array
    {
        $state = in_array($state, [ProductChange::ACCEPTED, ProductChange::REFUSED], true) ? $state : ProductChange::WAITING;
        $of = static fn (string $one) => ProductChange::query()->where('state', $one)->whereHas('product');

        return [
            'state' => $state,
            'waiting' => $this->waiting(),
            'changes' => $this->review->isKept()
                ? $of($state)->with(['product.translations', 'seller.shop'])->orderBy($state === ProductChange::WAITING ? 'sent_at' : 'decided_at', $state === ProductChange::WAITING ? 'asc' : 'desc')->paginate(self::PER_PAGE)->withQueryString()
                : null,
        ];
    }

    public function waiting(): int
    {
        return $this->review->isKept() ? ProductChange::query()->waiting()->whereHas('product')->count() : 0;
    }

    /** @return array{words: list<array<string, ?string>>, facts: list<array<string, string>>, pictures: array{now: list<array<string, mixed>>, then: list<array<string, mixed>>}|null, video: array{now: string, then: string}|null} */
    public function of(ProductChange $change): array
    {
        // What was already answered is shown as it stood when it was sent; what waits, beside what customers see at this moment.
        $now = $change->state === ProductChange::WAITING ? $this->parts->read($change->product_id) : $change->before;
        $then = $change->after;
        $pictures = PartsOfAProduct::PICTURES;

        return [
            'words' => [...$this->words(PartsOfAProduct::NAME, $now, $then), ...$this->words(PartsOfAProduct::DESCRIPTION, $now, $then)],
            'facts' => array_values(array_filter([
                isset($then[PartsOfAProduct::CATEGORY]) ? ['label' => translate('category'), 'now' => $this->categories($now[PartsOfAProduct::CATEGORY]), 'then' => $this->categories($then[PartsOfAProduct::CATEGORY])] : null,
                isset($then[PartsOfAProduct::BRAND]) ? ['label' => translate('brand'), 'now' => $this->brand($now[PartsOfAProduct::BRAND]), 'then' => $this->brand($then[PartsOfAProduct::BRAND])] : null,
            ])),
            'pictures' => isset($then[$pictures]) ? ['now' => $this->pictures($now[$pictures], $then[$pictures]), 'then' => $this->pictures($then[$pictures], $now[$pictures])] : null,
            'video' => isset($then[$pictures]) && (string) ($now[$pictures]['columns']['video_url'] ?? '') !== (string) ($then[$pictures]['columns']['video_url'] ?? '')
                ? ['now' => (string) ($now[$pictures]['columns']['video_url'] ?? ''), 'then' => (string) ($then[$pictures]['columns']['video_url'] ?? '')] : null,
        ];
    }

    /** @return list<array{field: string, language: string, now: string, then: string}> only the languages in which something is different */
    private function words(string $part, array $now, array $then): array
    {
        if (!isset($then[$part])) {
            return [];
        }
        [$before, $after] = [$this->parts->asRead($part, $now[$part]), $this->parts->asRead($part, $then[$part])];

        $words = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $language) {
            if (($before[$language] ?? '') !== ($after[$language] ?? '')) {
                $words[] = ['field' => TheChangeAsItsSellerReadsIt::words()[$part], 'language' => $language, 'now' => self::plain($before[$language] ?? ''), 'then' => self::plain($after[$language] ?? '')];
            }
        }

        return $words;
    }

    private static function plain(string $text): string
    {
        return trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/li|\/h\d)[^>]*>/i', "\n", $text) ?? $text)));
    }

    /** @return list<array{address: mixed, isTheCard: bool, isOnlyHere: bool}> */
    private function pictures(array $side, array $other): array
    {
        $theirs = PartsOfAProduct::picturesOf($other);

        return array_map(fn (string $path, string $name): array => [
            'address' => $this->storageLink(rtrim(dirname($path), '/'), $name, $this->storageOf($side, $name)),
            'isTheCard' => str_starts_with($path, 'product/thumbnail/'),
            'isOnlyHere' => !isset($theirs[$path]),
        ], array_keys(PartsOfAProduct::picturesOf($side)), array_values(PartsOfAProduct::picturesOf($side)));
    }

    private function storageOf(array $side, string $name): string
    {
        foreach (['images', 'color_image'] as $column) {
            foreach ((array) json_decode((string) ($side['columns'][$column] ?? '[]'), true) as $picture) {
                if (is_array($picture) && ($picture['image_name'] ?? null) === $name) {
                    return (string) ($picture['storage'] ?? 'public');
                }
            }
        }

        return (string) ($side['columns']['thumbnail_storage_type'] ?? 'public') ?: 'public';
    }

    private function categories(array $side): string
    {
        $ids = PartsOfAProduct::categoriesOf($side);
        $names = Category::query()->withoutGlobalScopes()->whereIn('id', $ids)->get()->pluck('name', 'id');

        return implode(' / ', array_map(static fn (int $id): string => $names[$id] ?? translate('not_found') . " ($id)", $ids)) ?: translate('none');
    }

    private function brand(array $side): string
    {
        $id = (int) ($side['columns']['brand_id'] ?? 0);

        return $id === 0 ? translate('none') : (string) (Brand::query()->withoutGlobalScopes()->find($id)?->name ?? translate('not_found') . " ($id)");
    }
}
