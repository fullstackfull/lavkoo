<?php

namespace App\Services\Theme;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;

/**
 * The brand and the department one of the shop's own pages is about: a brand's page, a department's page, or the page of a product, which has both.
 *
 * A section may be kept for some of them, and may show "the brand of this page" where it would otherwise name one. Both are answered here, once, for the website
 * and for the app. Nothing is read from the catalogue until a section asks.
 */
final class PageSubject
{
    public const OF_A_BRAND = ['shop-brand', 'shop-product'];

    public const OF_A_DEPARTMENT = ['shop-category', 'shop-product'];

    public const OF_EITHER = ['shop-brand', 'shop-category', 'shop-product'];

    public const ONLY_BRANDS = 'only_brands';

    public const ONLY_DEPARTMENTS = 'only_departments';

    public const FROM = 'subject_from';

    public const THE_PAGE = 'page';

    /** Which setting holds the brand or the department a section names. */
    private const NAMED_IN = ['brand_story' => ['brand', 'brand_id'], 'brand_showcase' => ['brand', 'brand_id'], 'category_showcase' => ['category', 'category_id']];

    private const DEEPEST_FIRST = ['sub_sub_category_id', 'sub_category_id', 'category_id'];

    private const DEPARTMENT_LEVELS = 3;

    /** @var array{brand: ?Brand, departments: list<int>}|null */
    private ?array $read = null;

    /** @param  array{product: ?string, brand: ?int, department: ?int}  $asked */
    private function __construct(private readonly string $page, private readonly array $asked)
    {
    }

    /** The website names it by the address of the page; an app names it beside the page it asks for. */
    public static function ofRequest(Request $request, string $page): self
    {
        $number = static fn (string $key): ?int => is_numeric($request->input($key)) && (int) $request->input($key) > 0 ? (int) $request->input($key) : null;
        $slug = $request->route()?->getName() === 'product' ? $request->route('slug') : $request->query('product_slug');

        return new self(page: $page, asked: [
            'product' => is_string($slug) ? $slug : null,
            'brand' => $number('brand_id'),
            'department' => collect(self::DEEPEST_FIRST)->map($number)->filter()->first(),
        ]);
    }

    public function brandId(): ?int
    {
        return in_array($this->page, self::OF_A_BRAND, true) ? $this->read()['brand']?->id : null;
    }

    /** The department itself: of a product, the innermost it is filed under. */
    public function departmentId(): ?int
    {
        return $this->departmentIds()[0] ?? null;
    }

    /** @return list<int> the department and all it lies in, innermost first */
    public function departmentIds(): array
    {
        return in_array($this->page, self::OF_A_DEPARTMENT, true) ? $this->read()['departments'] : [];
    }

    /** What tells this page's sections from those of another of its kind. */
    public function key(): string
    {
        return in_array($this->page, self::OF_EITHER, true) ? implode('.', [$this->brandId() ?? 0, ...$this->departmentIds()]) : '';
    }

    /**
     * Whether a section is kept for other brands or departments than those of this page. A department named stands for all that lies in it. A rule left from another
     * page, which this one does not offer, keeps nothing away.
     *
     * @param  array<string, mixed>  $settings
     */
    public function isKeptAway(array $settings): bool
    {
        $brands = in_array($this->page, self::OF_A_BRAND, true) ? ContentSource::pickedIds($settings[self::ONLY_BRANDS] ?? null) : [];
        $departments = in_array($this->page, self::OF_A_DEPARTMENT, true) ? ContentSource::pickedIds($settings[self::ONLY_DEPARTMENTS] ?? null) : [];

        return ($brands !== [] && !in_array($this->brandId(), $brands, true))
            || ($departments !== [] && array_intersect($departments, $this->departmentIds()) === []);
    }

    /**
     * The settings with the brand or the department of this page where they ask for it, or null where the page has none and there is nothing to draw.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    public function fill(string $type, array $settings): ?array
    {
        if (($settings[self::FROM] ?? null) !== self::THE_PAGE || !in_array($this->page, self::screensFor(type: $type), true)) {
            return $settings;
        }
        [$kind, $key] = self::NAMED_IN[$type] ?? [$settings['source'] ?? null, 'source_id'];
        if (!in_array($kind, ContentSource::SCOPED, true)) {
            return $settings;
        }
        $subject = $kind === 'brand' ? $this->brandId() : $this->departmentId();
        if ($subject === null) {
            return null;
        }
        $settings[$key] = $subject;

        return $type === 'brand_story' && empty($settings['title']) ? ['title' => (string) $this->read()['brand']?->name] + $settings : $settings;
    }

    /** @param  array<string, mixed>  $settings */
    public static function isAskedBy(array $settings): bool
    {
        return ($settings[self::FROM] ?? null) === self::THE_PAGE
            || ContentSource::pickedIds($settings[self::ONLY_BRANDS] ?? null) !== []
            || ContentSource::pickedIds($settings[self::ONLY_DEPARTMENTS] ?? null) !== [];
    }

    /** @return list<string> */
    private static function screensFor(string $type): array
    {
        return match (self::NAMED_IN[$type][0] ?? null) {
            'brand' => self::OF_A_BRAND,
            'category' => self::OF_A_DEPARTMENT,
            default => self::OF_EITHER,
        };
    }

    /** @return array{brand: ?Brand, departments: list<int>} */
    private function read(): array
    {
        return $this->read ??= $this->page === 'shop-product'
            ? $this->ofTheProduct()
            : ['brand' => $this->brand($this->asked['brand']), 'departments' => $this->upwardsFrom($this->asked['department'])];
    }

    /** @return array{brand: ?Brand, departments: list<int>} */
    private function ofTheProduct(): array
    {
        $product = $this->asked['product'] === null ? null : Product::query()->where('slug', $this->asked['product'])->first(['id', 'brand_id', ...self::DEEPEST_FIRST]);

        return [
            'brand' => $this->brand((int) $product?->brand_id),
            'departments' => array_values(array_filter(array_map(static fn (string $level): int => (int) $product?->{$level}, self::DEEPEST_FIRST))),
        ];
    }

    private function brand(?int $id): ?Brand
    {
        return $id ? Brand::query()->where('status', 1)->whereKey($id)->first(['id', 'name']) : null;
    }

    /** @return list<int> */
    private function upwardsFrom(?int $id): array
    {
        $line = [];
        while ($id && count($line) < self::DEPARTMENT_LEVELS && ($department = Category::query()->whereKey($id)->first(['id', 'parent_id'])) !== null) {
            $line[] = $department->id;
            $id = (int) $department->parent_id;
        }

        return $line;
    }
}
