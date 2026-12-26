<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCollection;
use App\Services\AuditLogger;
use App\Services\Commerce\CollectionResolver;
use App\Services\Commerce\CollectionRuleRegistry;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\ThemePermissionService;

/**
 * The sets of products a section of a theme can be filled from (F-048): the collections of the panel, each a name, the rules a product has to meet and an
 * order, by the panel's own registry of rules.
 *
 * **A set belongs to every market at once**: it has one row, and each market fills it from its own products. So it is read by everyone who may, and
 * written only by an operator who sees every market the platform has. A new one is switched off, and fills nothing until a section names it.
 */
final class PlatformProductSets
{
    public const STATES = ['active', 'draft'];

    public const OF_EVERY_MARKET = 'product_set_belongs_to_every_market';

    public const NAME_IS_TAKEN = 'product_set_name_is_taken';

    public const NOT_READY = 'product_sets_are_not_ready_here';

    private const SHOWN_AS_AN_EXAMPLE = 12;

    public function __construct(
        private readonly CollectionRuleRegistry $rules,
        private readonly CollectionResolver $resolver,
        private readonly ThemePermissionService $permissions,
        private readonly PlatformOwnProducts $products,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return array{sets: list<array<string, mixed>>, total: int} */
    public function all(PlatformAdminPrincipal $principal, int $offset, int $limit): array
    {
        $this->refuseUnlessReady();

        return [
            'total' => ProductCollection::query()->count(),
            'sets' => ProductCollection::query()->orderBy('name')->orderBy('id')->offset($offset)->limit($limit)->get()
                ->map(fn (ProductCollection $set): array => $this->described(principal: $principal, set: $set))->all(),
        ];
    }

    /** @return array<string, mixed> what the form of a set is drawn from */
    public function form(): array
    {
        return [
            'fields' => array_map(
                static fn (string $key, array $field): array => ['key' => $key, 'type' => $field['type'], 'operators' => $field['operators']],
                array_keys(CollectionRuleRegistry::FIELDS),
                CollectionRuleRegistry::FIELDS,
            ),
            'sorts' => CollectionRuleRegistry::SORTS,
            'categories' => $this->products->categories(),
            'brands' => Brand::query()->where('status', 1)->orderBy('name')->get(['id', 'name'])
                ->map(static fn (Brand $brand): array => ['id' => (int) $brand->id, 'name' => (string) $brand->getRawOriginal('name')])->all(),
        ];
    }

    /** @return array<string, mixed> a set with the first products its rules find in this market now, for one that is switched off as well */
    public function read(PlatformAdminPrincipal $principal, string $market, int $setId): array
    {
        $this->refuseUnlessReady();
        $set = ProductCollection::query()->find($setId) ?? throw PlatformAdminApiException::notFound(what: 'product_set');
        $found = $this->foundIn(market: $market, set: $set);
        $products = $this->products->narrowed(products: Product::query(), market: $market)->whereIn('id', $found)->get()
            ->sortBy(static fn (Product $product): int => (int) array_search($product->id, $found, true));

        return $this->described(principal: $principal, set: $set) + [
            'products' => $products->map(static fn (Product $product): array => ['id' => (int) $product->id, 'name' => (string) $product->getRawOriginal('name')])->values()->all(),
        ];
    }

    /** @return list<int> the products a section of this market's theme would show of the set, were it switched on */
    private function foundIn(string $market, ProductCollection $set): array
    {
        $asSwitchedOn = (clone $set)->forceFill(['status' => true]);
        $find = fn (): array => $this->resolver->resolve(collection: $asSwitchedOn, limit: self::SHOWN_AS_AN_EXAMPLE)->pluck('id')->all();
        $storefronts = StorefrontResolver::fromConfig();

        return $storefronts->isEnabled() ? $storefronts->contextOfRecordedCountry(countryCode: $market)->serve(callback: $find) : $find();
    }

    /** @return array<string, mixed> */
    public function rulesOfTheForm(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'rules' => ['present', 'array'], 'sort_by' => ['required', 'string', 'in:' . implode(',', CollectionRuleRegistry::SORTS)]];
    }

    /**
     * A new set that is switched off. The same one sent twice is the one that is there.
     *
     * @param array<string, mixed> $new the validated answer of {@see rulesOfTheForm()}
     *
     * @return array<string, mixed>
     */
    public function draft(PlatformAdminPrincipal $principal, array $new): array
    {
        $this->refuseUnlessTheirs(principal: $principal);
        $wanted = $this->checked(new: $new);
        $slug = ProductCollection::slugFor($wanted['name']);
        $taken = ProductCollection::query()->where('slug', $slug)->first();

        if ($taken !== null && $this->figuresOf(set: $taken) == ['state' => 'draft'] + $wanted) {
            return $this->described(principal: $principal, set: $taken);
        }

        if ($slug === '' || $taken !== null) {
            throw PlatformAdminApiException::notPossible(reason: self::NAME_IS_TAKEN);
        }

        $set = ProductCollection::query()->create($wanted + ['slug' => $slug, 'status' => false]);
        $this->audit->record(action: 'commerce.collection_created', subject: $set, after: $wanted);

        return $this->described(principal: $principal, set: $set->refresh());
    }

    /**
     * @param array<string, mixed> $new the validated answer of {@see rulesOfTheForm()}
     *
     * @return array{set: array<string, mixed>, before: array<string, string>, after: array<string, string>}
     */
    public function change(PlatformAdminPrincipal $principal, int $setId, string $stamp, array $new): array
    {
        return $this->write(principal: $principal, setId: $setId, stamp: $stamp, wanted: $this->checked(new: $new));
    }

    /** @return array{set: array<string, mixed>, before: array<string, string>, after: array<string, string>} */
    public function switch(PlatformAdminPrincipal $principal, int $setId, string $stamp, string $state): array
    {
        return $this->write(principal: $principal, setId: $setId, stamp: $stamp, wanted: ['state' => $state]);
    }

    /**
     * @param array<string, mixed> $wanted
     *
     * @return array{set: array<string, mixed>, before: array<string, string>, after: array<string, string>}
     */
    private function write(PlatformAdminPrincipal $principal, int $setId, string $stamp, array $wanted): array
    {
        $this->refuseUnlessTheirs(principal: $principal);
        $set = ProductCollection::query()->lockForUpdate()->find($setId) ?? throw PlatformAdminApiException::notFound(what: 'product_set');
        $stands = $this->figuresOf(set: $set);

        if (PlatformRowStamp::hasSomethingToChange(what: 'product_set', stamp: $stamp, stands: $stands, wanted: $wanted, current: $this->described(principal: $principal, set: $set))) {
            $set->fill(array_diff_key($wanted, ['state' => true]));
            if (isset($wanted['state'])) {
                $set->status = $wanted['state'] === 'active';
            }
            $set->save();
            $this->audit->record(action: 'commerce.collection_updated', subject: $set, before: $stands, after: $this->figuresOf(set: $set));
        }

        $changed = array_filter($wanted, static fn (mixed $value, string $key): bool => $value != $stands[$key], ARRAY_FILTER_USE_BOTH);

        return [
            'set' => $this->described(principal: $principal, set: $set->refresh()),
            'before' => self::written(figures: array_intersect_key($stands, $changed)),
            'after' => self::written(figures: $changed),
        ];
    }

    /**
     * @param array<string, mixed> $new
     *
     * @return array{name: string, rules: list<array<string, mixed>>, sort_by: string}
     */
    private function checked(array $new): array
    {
        $checked = $this->rules->validate(rows: $new['rules']);

        if ($checked['errors'] !== []) {
            throw PlatformAdminApiException::invalidBody(errors: ['rules' => $checked['errors']]);
        }

        return ['name' => trim($new['name']), 'rules' => $checked['rules'], 'sort_by' => $new['sort_by']];
    }

    private function refuseUnlessReady(): void
    {
        $this->resolver->ready() || throw PlatformAdminApiException::notPossible(reason: self::NOT_READY);
    }

    private function refuseUnlessTheirs(PlatformAdminPrincipal $principal): void
    {
        $this->refuseUnlessReady();

        if (!$this->areAllTheirs(principal: $principal)) {
            throw PlatformAdminApiException::notPossible(reason: self::OF_EVERY_MARKET);
        }

        if (!$this->permissions->canEdit(countries: StorefrontResolver::fromConfig()->configuredCountries())) {
            throw PlatformAdminApiException::panelPermissionMissing(module: ThemePermissionService::EDIT);
        }
    }

    private function areAllTheirs(PlatformAdminPrincipal $principal): bool
    {
        return array_diff(StorefrontResolver::fromConfig()->configuredCountries(), $principal->markets) === [];
    }

    /** @return array<string, mixed> */
    private function described(PlatformAdminPrincipal $principal, ProductCollection $set): array
    {
        $figures = $this->figuresOf(set: $set);

        return ['id' => (int) $set->id] + $figures + [
            'may_change' => $this->areAllTheirs(principal: $principal),
            'stamp' => PlatformRowStamp::of(figures: $figures),
        ];
    }

    /** @return array{state: string, name: string, rules: list<array<string, mixed>>, sort_by: string} */
    private function figuresOf(ProductCollection $set): array
    {
        return ['state' => $set->status ? 'active' : 'draft', 'name' => (string) $set->name, 'rules' => $set->ruleRows(), 'sort_by' => (string) $set->sort_by];
    }

    /**
     * @param array<string, mixed> $figures
     *
     * @return array<string, string>
     */
    private static function written(array $figures): array
    {
        return array_map(static fn (mixed $value): string => is_array($value) ? (string) json_encode($value) : (string) $value, $figures);
    }
}
