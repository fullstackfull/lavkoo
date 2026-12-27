<?php

namespace App\Services;

use App\Packages\AdvanceSearch\AdvanceSearch;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Staff\StaffSearchHits;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;

/**
 * Drops from the header search what the signed-in employee's role does not hold. The search package filters only its menu hits by module;
 * the customers, vendors, orders, coupons and the rest it finds in the database come back for every employee, so both search controllers
 * (the classic header and the v2 sidebar modal) run what they answer, fresh results and recent searches alike, through here.
 *
 * An employee whose countries name roles of their own (g:254) is asked by WHAT WAS FOUND: an order, a refund or a product is a country's,
 * so one country that may read it is enough here and `StaffSearchHits` keeps that country's rows alone; a customer, a seller or a coupon
 * names no country in this search, so every country of theirs has to allow it; a page is a link, shown as the menu shows it.
 */
class AdvancedSearchPermissionFilter
{
    /**
     * Map of result-group "type" → module-permission key. Types come from
     * the keys returned by AdvanceSearch::searchAllList() / getModels() and
     * the buckets in AdvancedSearchService::getSortRecentSearchByType().
     */
    private const TYPE_TO_MODULE = [
        'products' => 'catalog',
        'categories' => 'catalog',
        'brands' => 'catalog',
        'orders' => 'orders',
        'refund_requests' => 'orders',
        'users' => 'people',
        'sellers' => 'people',
        'delivery_men' => 'people',
        'subscriptions' => 'people',
        'coupons' => 'marketing',
        'blogs' => 'marketing',
        'contacts' => 'help_and_support',
        'business_pages' => 'business_settings',
    ];

    /**
     * Lazy-built URI → module-permission key map, derived per-request from
     * AdvanceSearch::adminMenuWithRoutes(). Each menu entry there already
     * declares its "module" — that's the same field
     * AdminMenuWithRoutesTrait::getAdminMenuWithRoutes() filters on, so we
     * inherit a single source of truth and avoid maintaining a parallel
     * hard-coded list that drifts whenever a menu item is added or moved.
     *
     * @var array<string, string>|null
     */
    private ?array $uriToModuleCache = null;

    public function __construct(private readonly StaffModuleAccess $access)
    {
    }

    /** The permission a kind of hit is read with, or null for a page, whose own address decides it. */
    public static function moduleOfType(string $type): ?string
    {
        return self::TYPE_TO_MODULE[$type] ?? null;
    }

    /**
     * Drop items the current employee isn't permitted to see. Operates on
     * the grouped-by-type array shape used by both searchAllList() and
     * getSortRecentSearchByType(). Empty groups are removed entirely so
     * the view doesn't render empty section headers.
     */
    public function filterByPermission(array $grouped): array
    {
        foreach ($grouped as $type => $items) {
            $kept = [];
            foreach ($items as $item) {
                $itemArr = is_array($item) ? $item : (array)$item;
                $uri = (string)($itemArr['uri'] ?? $itemArr['route_uri'] ?? '');
                $module = $this->resolveModule((string)$type, $uri);
                if ($module === null || $this->mayRead(type: (string)$type, module: $module)) {
                    $kept[] = $item;
                }
            }
            if (empty($kept)) {
                unset($grouped[$type]);
            } else {
                $grouped[$type] = array_values($kept);
            }
        }

        return $grouped;
    }

    private function mayRead(string $type, string $module): bool
    {
        $namesNoCountry = self::moduleOfType(type: $type) !== null && !StaffSearchHits::belongsToAMarket(type: $type);

        return $namesNoCountry
            ? $this->access->everywhere(admin: auth('admin')->user(), permissions: explode(',', $module))
            : $this->access->somewhere(admin: auth('admin')->user(), permissions: explode(',', $module));
    }

    /**
     * Resolve a module key for a result item. Returns null when neither
     * the entity type nor the URI matches anything we know — caller treats
     * null as "allow" so unmapped routes (e.g. third-party addon pages)
     * stay searchable instead of silently disappearing.
     */
    private function resolveModule(string $type, string $uri): ?string
    {
        if (isset(self::TYPE_TO_MODULE[$type])) {
            return self::TYPE_TO_MODULE[$type];
        }

        $uri = ltrim($uri, '/');
        if ($uri === '') {
            return null;
        }

        $map = $this->getUriToModuleMap();
        if (isset($map[$uri])) {
            return $map[$uri];
        }

        $askedByTheRoute = $this->moduleTheRouteAsksFor(uri: $uri);
        if ($askedByTheRoute !== null) {
            return $askedByTheRoute;
        }

        // Longest-prefix fallback for dynamic URIs that share a path root
        // with a menu entry (e.g. admin/products/update/15 picks up the
        // module from admin/products/list/in-house's "catalog").
        $bestPrefix = '';
        $bestModule = null;
        foreach ($map as $menuUri => $module) {
            $root = $this->uriRoot($menuUri);
            if ($root !== '' && str_starts_with($uri, $root . '/') && strlen($root) > strlen($bestPrefix)) {
                $bestPrefix = $root;
                $bestModule = $module;
            }
        }

        return $bestModule;
    }

    /** The permission in front of the page itself, for a page the menu table does not list; null when the address is of no page or its page asks for none. */
    private function moduleTheRouteAsksFor(string $uri): ?string
    {
        $path = '/' . strtok($uri, '?#');
        $route = collect(Route::getRoutes()->get('GET'))->first(fn (RegisteredRoute $route): bool => $route->matches(request: new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $path])));
        $module = collect($route?->gatherMiddleware())->first(fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'module:'));

        return $module === null ? null : substr($module, strlen('module:'));
    }

    /**
     * Build the URI → module map by reading AdvanceSearch's menu table —
     * the same data getAdminMenuWithRoutes() filters by permission, so
     * adding a new sidebar entry there flows straight through to advance
     * search permission filtering with no controller change required.
     *
     * Entries with an empty "module" (dashboard, etc.) are skipped: those
     * pages are visible to everyone, so leaving them out makes the resolver
     * fall through to "allow" rather than gating them on a non-existent key.
     *
     * @return array<string, string>
     */
    private function getUriToModuleMap(): array
    {
        if ($this->uriToModuleCache !== null) {
            return $this->uriToModuleCache;
        }
        $map = [];
        $advanceSearch = new AdvanceSearch('admin', '');
        foreach ($advanceSearch->adminMenuWithRoutes() as $entry) {
            $uri = ltrim((string)($entry['uri'] ?? ''), '/');
            $module = (string)($entry['module'] ?? '');
            if ($uri !== '' && $module !== '' && !isset($map[$uri])) {
                $map[$uri] = $module;
            }
        }
        return $this->uriToModuleCache = $map;
    }

    /**
     * Trim the trailing detail segment (status/id) off a menu URI so it can
     * be used as a path prefix for dynamic detail routes — e.g. the menu
     * entry "admin/orders/list/all" yields the root "admin/orders" so a
     * search hit on "admin/orders/details/15" resolves to the same module.
     */
    private function uriRoot(string $uri): string
    {
        $parts = explode('/', $uri);
        if (count($parts) <= 2) {
            return $uri;
        }
        return $parts[0] . '/' . $parts[1];
    }
}
