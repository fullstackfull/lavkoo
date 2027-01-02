<?php

declare(strict_types=1);

namespace App\Packages\AdvanceSearch;

use App\Packages\AdvanceSearch\Traits\AdminMenuWithRoutesTrait;
use App\Packages\AdvanceSearch\Traits\ModelsWithRoutesTrait;
use App\Services\Address\AddressCountry;
use App\Services\Address\AddressSchema;
use App\Services\DeliverySyria\DeliverySyriaConfigService;
use App\Services\Marketplace\Buying\BuyingRule;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;

class AdvanceSearch
{
    use ModelsWithRoutesTrait;
    use AdminMenuWithRoutesTrait;

    public const PAGE_TYPE = 'page';
    public const MENTION_TYPE = 'mention';

    /** Pages first, then the rows of the tables and at the foot of each kind the list that holds them all, and last the pages that only mention the words. */
    private const PRIORITY_OF_A_PAGE = 2;
    private const PRIORITY_OF_A_ROW = 3;
    private const PRIORITY_OF_A_LIST = 4;
    private const PRIORITY_OF_A_MENTION = 5;
    private const PAGES_A_TELLING_WORD_STANDS_ON = 12;

    /** The pages about what goes from one country into another: a shop of one country is not led to them. */
    private const PAGES_BETWEEN_COUNTRIES = ['admin/shipping/cross-border-pairs', 'admin/shipping/destination-permissions', self::PAGE_OF_THE_ROUTE_RATES];

    private const PAGE_OF_THE_ROUTE_RATES = 'admin/shipping/route-rates';

    /** The regions and cities of the Saudi addresses, found where the menu leads to them. */
    private const PAGES_OF_THE_ADDRESS_SYSTEM = [
        'admin/address-system', 'admin/address-system/abilities', 'admin/address-system/regions', 'admin/address-system/cities', 'admin/address-system/legacy', 'admin/address-system/import',
    ];

    /** Pages of several markets that a shop of one country still needs, by the name they carry there. */
    private const NAMES_IN_ONE_COUNTRY = ['admin/notification-accounts' => 'messages_that_were_never_delivered'];

    /** Pages that name the country of a Saudi shop. */
    private const NAMES_IN_A_SAUDI_SHOP = ['admin/third-party/payment-method/myfatoorah' => 'MyFatoorah_Saudi_Arabia'];

    protected string $keyword = '';
    protected string $type = '';
    private ?array $staffCountries = null;
    private bool $staffCountriesAreKnown = false;
    private ?WordsOfThePanel $words = null;

    public function __construct(string $type = '', ?string $keyword = null)
    {
        $this->type = $type;
        $this->keyword = $keyword ?? '';
    }


    /** The names of the groups a search comes back in: the menu, the pages of the route index and one for each searched table. */
    public function getResultTypes(): array
    {
        return array_values(array_unique([
            ...array_column($this->adminMenuWithRoutes(), 'type'),
            self::PAGE_TYPE,
            self::MENTION_TYPE,
            ...array_keys($this->getModels()),
        ]));
    }

    /** @return array<string, list<array<string, mixed>>> the hits of every group, the group and the hit whose name holds the typed words first */
    public function searchAllList(): array
    {
        $typed = TypedWords::of(typed: $this->keyword);
        $menu = $this->searchMenuList();
        $hits = [...$menu, ...array_filter($this->searchPageList(), static fn (array $page): bool => !in_array($page['uri'], array_column($menu, 'uri'), true)), ...$this->searchModelList()];

        return collect($hits)
            ->whereNotIn('uri', $this->getThemeWiseSkipRoutesList())
            ->map(static fn (array $hit): array => $hit + ['match_score' => (int) TypedWords::allStandIn(text: (string) $hit['page_title_value'], words: $typed)])
            ->sortBy([['match_score', 'desc'], ['priority', 'asc']])
            ->groupBy('type')
            ->map(static fn ($hits) => $hits->unique('uri')->values())
            ->toArray();
    }

    /** @return list<string> the pages the search leads nobody to, among them the one whose own switch keeps it closed */
    public function getThemeWiseSkipRoutesList(): array
    {
        return [
            'admin/pages-and-media/features-section',
            'admin/brand/add-new',
            ...StorefrontResolver::fromConfig()->isEnabled() ? [] : self::PAGES_BETWEEN_COUNTRIES,
            ...config('gcc.shipping.cross_border_rates.screen', false) ? [] : [self::PAGE_OF_THE_ROUTE_RATES],
            ...app(DeliverySyriaConfigService::class)->isOfferedToThisShop() ? [] : [DeliverySyriaConfigService::PAGE],
            ...app(BuyingRule::class)->isOn() ? [] : [BuyingRule::PAGE],
            ...AddressSchema::isOfferedToThisShop() ? [] : self::PAGES_OF_THE_ADDRESS_SYSTEM,
        ];
    }

    /** @return list<array<string, mixed>> the pages of the menu whose name or whose English words hold what was typed */
    public function searchMenuList(): array
    {
        if ($this->type !== 'admin') {
            return [];
        }

        $found = [];
        foreach ($this->getAdminMenuWithRoutes() as $page) {
            $asked = [$page['page_title'], ...array_map(trim(...), explode(',', $page['keywords']))];
            if ($this->words()->firstThatHoldsWhatWasTyped(keys: $asked) !== null) {
                $found[$page['uri']] ??= ['page_title_value' => $this->words()->say(key: $page['page_title'])] + $page;
            }
        }

        return array_values($found);
    }

    /**
     * The pages of the panel by their name, and after the rows of the tables those that only show a sentence with the typed words, each with that sentence. A
     * sentence of very many pages, like the word on a button, tells nothing of any of them; of the lists that differ in their state alone the first is named.
     * `generate:admin-routes-json` writes which words a page asks for.
     *
     * @return list<array<string, mixed>>
     */
    public function searchPageList(): array
    {
        $routes = array_column($this->indexOfThePages(file: 'admin_formatted_routes'), null, 'key');
        $pages = array_filter($this->indexOfThePages(file: 'lang/en'), static fn (array $page): bool => isset($routes[$page['key']]));
        $pagesWithTheWord = array_count_values(array_merge([], ...array_map(static fn (array $page): array => array_keys($page['keywords']), array_values($pages))));
        $namesHere = $this->namesInThisShop();
        $saidNowhereHere = array_diff(self::NAMES_IN_A_SAUDI_SHOP, $namesHere);

        $found = [];
        foreach ($pages as $page) {
            $route = $routes[$page['key']];
            $title = $namesHere[$route['uri']] ?? $page['page_title'];
            $name = $this->words()->say(key: $title);
            if ($this->words()->holdWhatWasTyped(key: $title)) {
                $found[$route['uri']] = $this->hit(type: self::PAGE_TYPE, name: $name, uri: $route['uri'], priority: self::PRIORITY_OF_A_PAGE);
                continue;
            }

            $ofFewPages = array_filter(array_diff(array_keys($page['keywords']), $saidNowhereHere), static fn (string|int $word): bool => $pagesWithTheWord[$word] <= self::PAGES_A_TELLING_WORD_STANDS_ON);
            $sentence = $this->words()->firstThatHoldsWhatWasTyped(keys: array_map(strval(...), $ofFewPages));
            if ($sentence !== null) {
                $found['view ' . $route['view']] ??= $this->hit(type: self::MENTION_TYPE, name: $name, uri: $route['uri'], priority: self::PRIORITY_OF_A_MENTION)
                    + ['about' => $this->words()->say(key: $sentence)];
            }
        }

        return array_values($found);
    }

    /** @return array<string, string> the pages that go by another name in this shop than the index gives them */
    private function namesInThisShop(): array
    {
        return [
            ...StorefrontResolver::fromConfig()->isEnabled() ? [] : self::NAMES_IN_ONE_COUNTRY,
            ...AddressCountry::isSaudi(HomeCountry::code()) ? self::NAMES_IN_A_SAUDI_SHOP : [],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function indexOfThePages(string $file): array
    {
        $path = public_path('json/admin/' . $file . '.json');

        return File::exists($path) ? (json_decode(File::get($path), true) ?? []) : [];
    }

    private function words(): WordsOfThePanel
    {
        return $this->words ??= new WordsOfThePanel(language: getDefaultLanguage(), typed: TypedWords::of(typed: $this->keyword));
    }

    /** The countries a restricted employee works with, when this is the search of the admin header; null for everyone else. */
    private function staffCountries(): ?array
    {
        if (!$this->staffCountriesAreKnown) {
            $this->staffCountries = $this->type === 'admin' ? app(StaffCountryScope::class)->countriesHeldBy(admin: auth('admin')->user()) : null;
            $this->staffCountriesAreKnown = true;
        }

        return $this->staffCountries;
    }

    /** @return list<array<string, mixed>> the rows of the tables that hold the typed words, and the list of a kind that has more of them or whose rows have no page of their own */
    public function searchModelList(): array
    {
        if (trim($this->keyword) === '') {
            return [];
        }

        $hits = [];
        foreach ($this->getModels() as $type => $kind) {
            $found = app(RowsThatHoldTheWords::class)->of(kind: $kind, typed: $this->keyword, countries: $this->staffCountries())
                ->map(static fn (Model $row): FoundRow => new FoundRow(type: $type, kind: $kind, row: $row));

            foreach ($found->take(RowsThatHoldTheWords::AT_MOST) as $row) {
                if ($row->itsPage() !== null) {
                    $hits[] = $this->hit(type: $type, name: $row->isCalled(), uri: $row->itsPage(), priority: self::PRIORITY_OF_A_ROW)
                        + [$row->standsBesideItOnlyNow() ? 'now' : 'about' => $row->besideItsName(), 'image' => $row->picture()];
                }
            }
            foreach ($found->filter(static fn (FoundRow $row): bool => $found->count() > RowsThatHoldTheWords::AT_MOST || $row->itsPage() === null)->unique(static fn (FoundRow $row): ?string => $row->itsList()) as $row) {
                if ($row->itsList() !== null) {
                    $hits[] = $this->hit(type: $type, name: $row->itsListIsCalled(), uri: $row->itsList(), priority: self::PRIORITY_OF_A_LIST) + ['is_a_list' => true];
                }
            }
        }

        return $hits;
    }

    /** The name of the field a list of the search is searched by, or null for an address that is no such list. */
    public function fieldThatSearches(string $uri): ?string
    {
        foreach ($this->getModels() as $kind) {
            $list = '/^' . preg_replace('/\\\{\w+\\\}/', '[\w-]+', preg_quote((string) $kind['list'], '/')) . '$/';
            if ($kind['list'] !== null && preg_match($list, trim($uri, '/')) === 1) {
                return $kind['asks'] ?? 'searchValue';
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function hit(string $type, string $name, string $uri, int $priority): array
    {
        return [
            'page_title' => $name,
            'page_title_value' => $name,
            'key' => base64_encode('dbsearch' . $uri),
            'uri' => $uri,
            'uri_count' => count(explode('/', $uri)),
            'method' => 'GET',
            'keywords' => mb_strtolower($this->keyword),
            'type' => $type,
            'priority' => $priority,
        ];
    }
}
