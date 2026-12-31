<?php

namespace App\Services\Notification;

use App\Services\Theme\Channel;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ExperiencePage;
use App\Models\FlashDeal;
use App\Models\Product;
use App\Models\Shop;
use App\Services\Theme\ExperiencePageService;
use App\Services\Theme\LinkComposer;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * The page a tap on a broadcast opens, chosen the way a banner of the theme builder is given its page: the same kinds, written as the same
 * address by {@see LinkComposer}, which the website opens and the app reads through its own links.
 */
final class WhereABroadcastLeads
{
    public const COLUMN = 'link';

    private const TABLE = 'notifications';

    private const MOST = 20;

    /** The kinds somebody chooses one of, found by its name. */
    public const FOUND_BY_NAME = ['product', 'category', 'brand', 'vendor', 'campaign', 'page'];

    public const KINDS = ['none', ...self::FOUND_BY_NAME, 'collection', 'search', 'cart', 'url'];

    public function __construct(
        private readonly LinkComposer $links,
        private readonly ExperiencePageService $pages,
        private readonly StorefrontThemeResolver $themes,
    ) {
    }

    /** Whether the installation has the column: a release runs before its migrations do. */
    public static function isReady(): bool
    {
        return Schema::hasColumn(self::TABLE, self::COLUMN);
    }

    /** The key of what a kind is called, as the theme builder calls it. */
    public function nameOf(string $kind): string
    {
        return ['none' => 'the_list_of_notices', 'campaign' => 'flash_deal', 'page' => 'a_page_you_composed', 'collection' => 'a_list_page',
            'search' => 'search_results', 'url' => 'another_address'][$kind] ?? $kind;
    }

    /** @return list<string> */
    public function collections(): array
    {
        return array_keys(LinkComposer::COLLECTIONS);
    }

    /**
     * The address of what was chosen. Null for nothing, and for a choice that names nothing.
     *
     * @param  array<string, mixed>  $chosen  what was chosen of each kind
     */
    public function addressOf(?string $kind, array $chosen): ?string
    {
        return in_array($kind, self::KINDS, true) ? $this->links->compose(kind: $kind, reference: $chosen[$kind] ?? null) : null;
    }

    /**
     * What to store, or nothing at all while the migration has not run.
     *
     * @param  array<string, mixed>  $chosen
     * @return array{link?: string|null}
     */
    public function columnFor(?string $kind, array $chosen): array
    {
        return self::isReady() ? [self::COLUMN => $this->addressOf(kind: $kind, chosen: $chosen)] : [];
    }

    /**
     * The choice behind a stored address.
     *
     * @return array{kind: string, reference: mixed, label: ?string}
     */
    public function chosenIn(?string $link): array
    {
        $choice = $this->links->describe(link: $link);
        if ($choice['kind'] === 'campaign') {
            $choice['label'] = FlashDeal::find($choice['reference'])?->title;
        }

        return $choice;
    }

    /**
     * What there is of a kind, by its name.
     *
     * @return list<array{id: int|string, name: string}>
     */
    public function find(string $kind, string $words): array
    {
        return match ($kind) {
            'product' => $this->named(rows: Product::active(), words: $words),
            'category' => $this->named(rows: Category::query(), words: $words),
            'brand' => $this->named(rows: Brand::where('status', 1), words: $words),
            'vendor' => $this->named(rows: Shop::active(), words: $words),
            'campaign' => $this->named(rows: FlashDeal::where(['deal_type' => 'flash_deal', 'status' => 1]), words: $words, by: 'title'),
            'page' => $this->pagesNamed(words: $words),
            default => [],
        };
    }

    /** @return list<array{id: int, name: string}> */
    private function named(Builder $rows, string $words, string $by = 'name'): array
    {
        return $rows->when($words !== '', fn (Builder $query) => $query->where($by, 'like', '%' . $words . '%'))
            ->orderBy($by)->take(self::MOST)->get()
            ->map(fn ($row) => ['id' => (int) $row->id, 'name' => (string) $row->{$by}])->values()->all();
    }

    /** @return list<array{id: string, name: string}> */
    private function pagesNamed(string $words): array
    {
        return collect($this->pages->forChannel((int) ($this->themes->activeTheme()?->id ?? 0), Channel::WEB))
            ->filter(fn (array $page) => $page['enabled'] && $page['kind'] === ExperiencePage::KIND_CUSTOM
                && ($words === '' || mb_stripos($page['title'] . ' ' . $page['slug'], $words) !== false))
            ->map(fn (array $page) => ['id' => $page['slug'], 'name' => $page['title']])
            ->values()->all();
    }
}
