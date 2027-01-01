<?php

namespace App\Services\Marketplace;

use App\Models\PaymentRoutingRule;
use App\Models\Scopes\StaffCountryPaymentRoutingScope;
use App\Services\Payments\Engine\ChannelOfTheRequest;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Payment orchestration — resolves which gateways an order may use, and in what order (Phase 3,
 * Stage E).
 *
 * The non-breaking contract: `resolve()` is given the gateways the platform already assembled and
 * returns them **unchanged when no rule matches**. Rules only ever hide a gateway or float a preferred
 * one to the front; they never invent a gateway that was not already available. So checkout behaves
 * exactly as today until rules exist and a caller consults this.
 */
class PaymentRoutingService
{
    /**
     * Filter and order a list of available gateway codes for an order context.
     *
     * A rule may also name a STOREFRONT, which is not the same as the destination it already named: the
     * `country` column is where the parcel goes, the `storefront` column is which shop the rule governs.
     * The shop is read from the request here rather than passed in, because that is what it is a property
     * of; a rule naming no storefront governs every shop, which is how every rule written before the
     * column behaved.
     *
     * A rule that names an amount is judged in the currency its limits are in ({@see RoutingLimitCurrency}).
     *
     * @param array<int, string> $availableGateways gateway codes the platform offers
     * @param float $amount the order's total in the currency its shop prices in, never the unit it is stored in where the two differ
     * @return array<int, string> the resolved list — hidden gateways removed, preferred ones first
     */
    public function resolve(array $availableGateways, float $amount = 0.0, ?string $country = null): array
    {
        $available = array_values(array_unique($availableGateways));
        if ($available === [] || !Schema::hasTable('payment_routing_rules')) {
            return $available;
        }

        ['hidden' => $hidden, 'preferred' => $preferredOrder] = $this->judge(
            gateways: $available,
            amount: $amount,
            country: $country,
            storefront: $this->storefrontBeingServed(),
            currency: $this->currencyInForce(...),
            channel: ChannelOfTheRequest::value(),
        );

        // Remove hidden gateways.
        $remaining = array_values(array_filter($available, fn ($g) => !isset($hidden[$g])));

        // Preferred (that survived hiding), in priority order, then the rest in their original order.
        asort($preferredOrder);
        $preferred = array_values(array_filter(array_keys($preferredOrder), fn ($g) => in_array($g, $remaining, true)));

        $rest = array_values(array_filter($remaining, fn ($g) => !in_array($g, $preferred, true)));

        return array_merge($preferred, $rest);
    }

    /**
     * The one place a rule is judged: which of these gateways it hides, and which it prefers and by what priority. What hides beats what prefers.
     *
     * Asked for a context that is named in full, and not only for the request being served, so that a preview of another market reads the rules as that
     * market's checkout does.
     *
     * @param list<string> $gateways
     * @param float|string|null $amount null where there is no order yet: a rule that names an amount is then left alone
     * @param Closure|string|null $currency asked for only once a rule names one or an amount
     * @return array{hidden: array<string, true>, preferred: array<string, int>}
     */
    public function judge(array $gateways, float|string|null $amount, ?string $country, ?string $storefront, Closure|string|null $currency, ?string $channel): array
    {
        $judged = ['hidden' => [], 'preferred' => []];
        if ($gateways === [] || !Schema::hasTable('payment_routing_rules')) {
            return $judged;
        }
        $limits = app(RoutingLimitCurrency::class);
        foreach ($this->activeRules() as $rule) {
            $gateway = $rule->gateway_code;
            if (!in_array($gateway, $gateways, true) || !$rule->channelMatches($channel)) {
                continue;
            }
            if ($rule->namesACurrency() || $rule->namesAnAmount()) {
                $currency = value($currency);
            }
            if ($rule->namesACurrency() && !$rule->currencyMatches($currency)) {
                continue;
            }
            if ($rule->namesAnAmount() && $amount === null) {
                continue;
            }
            $total = $rule->namesAnAmount() ? $limits->orderTotalFor(rule: $rule, amount: $amount, currency: $currency) : null;
            if (!$rule->matches(amount: $total, country: $country, storefront: $storefront)) {
                continue;
            }
            if ($rule->action === PaymentRoutingRule::ACTION_HIDE) {
                $judged['hidden'][$gateway] = true;
            } elseif ($rule->action === PaymentRoutingRule::ACTION_PREFER) {
                $judged['preferred'][$gateway] ??= $rule->priority;
            }
        }

        return $judged;
    }

    /**
     * Apply routing to a list of gateway *models* rather than bare codes.
     *
     * Each model's gateway code is read from `$codeAttribute` (default `key_name`, the storefront
     * Setting field). The models are returned re-ordered and filtered by the same rules `resolve()`
     * applies to codes — callers get their own models back, so a view iterating the collection (its
     * `->key_name`, its `count()`) is untouched. With no active rule the models come back in their
     * original order, so the caller behaves exactly as before it consulted this.
     *
     * @param  iterable $models  gateway models carrying a code attribute
     * @return \Illuminate\Support\Collection
     */
    public function applyToModels($models, float $amount = 0.0, ?string $country = null, string $codeAttribute = 'key_name')
    {
        $models = collect($models);
        if ($models->isEmpty()) {
            return $models;
        }

        $codes = $models->pluck($codeAttribute)->filter()->values()->all();

        return $this->inTheOrderOf(codes: $this->resolve($codes, $amount, $country), models: $models, codeAttribute: $codeAttribute);
    }

    /**
     * The same list, judged where there is NO order to judge against -- the global config response.
     *
     * /api/v1/config is asked before there is a cart, an amount or a delivery address, so most rules
     * cannot be decided there: a rule bound to an amount band or to a country might or might not apply
     * to the order the customer goes on to place, and removing a method on a maybe would hide a method
     * the customer is entitled to. ONLY rules that name neither an amount band nor a country are
     * applied, because those apply wherever they are read.
     *
     * Deliberately NOT resolve($available, 0.0, null): a rule with only a max_amount matches an amount
     * of zero, so passing zero would let an amount-bound rule hide a method from every mobile client.
     *
     * @param array<int, string> $availableGateways
     * @return array<int, string>
     */
    public function resolveWithoutAnOrder(array $availableGateways): array
    {
        $available = array_values(array_unique($availableGateways));
        if ($available === [] || !Schema::hasTable('payment_routing_rules')) {
            return $available;
        }

        $hidden = [];
        foreach ($this->activeRules() as $rule) {
            if ($rule->action === PaymentRoutingRule::ACTION_HIDE && $rule->appliesEverywhere() && in_array($rule->gateway_code, $available, true)) {
                $hidden[$rule->gateway_code] = true;
            }
        }

        return array_values(array_filter($available, static fn ($gateway) => !isset($hidden[$gateway])));
    }

    /**
     * Apply the same judgement to gateway MODELS where there is no order, keeping the caller's own models.
     *
     * @return \Illuminate\Support\Collection
     */
    public function applyToModelsWithoutAnOrder($models, string $codeAttribute = 'key_name')
    {
        $models = collect($models);
        if ($models->isEmpty()) {
            return $models;
        }

        $kept = $this->resolveWithoutAnOrder($models->pluck($codeAttribute)->filter()->values()->all());
        return $this->inTheOrderOf(codes: $kept, models: $models, codeAttribute: $codeAttribute);
    }

    /**
     * The same list, judged for a STOREFRONT rather than for an order (J-09.4).
     *
     * This sits between `resolve()` and `resolveWithoutAnOrder()`, and the difference is what is known. The config answer of a market
     * knows its COUNTRY -- the app says which storefront it is asking for, and that storefront stands in one -- so a rule bound to a country
     * can be judged there, which is exactly what `resolveWithoutAnOrder()` had to skip. What is still unknown is the AMOUNT: there is no cart yet, so a rule bound to an
     * amount band might or might not apply to the order the customer goes on to place, and hiding a method on that maybe would hide a
     * method the customer is entitled to. Such a rule is left alone here too.
     *
     * A rule naming no country covers every destination (`countryMatches`), so the everywhere-rules `resolveWithoutAnOrder()` applies are
     * applied here as well: this list is never wider than that one.
     *
     * @param array<int, string> $availableGateways
     * @return array<int, string>
     */
    public function resolveForStorefront(array $availableGateways, string $storefront): array
    {
        $available = array_values(array_unique($availableGateways));
        if ($available === [] || !Schema::hasTable('payment_routing_rules')) {
            return $available;
        }

        $country = StorefrontCountry::of($storefront);
        $currency = $this->currencyInForce();
        $channel = ChannelOfTheRequest::value();
        $hidden = [];
        foreach ($this->activeRules() as $rule) {
            // The storefront is the one being asked about, which is the whole input this method has, so a
            // rule bound to a storefront is judged here as well as one bound to a destination -- which is
            // the country that storefront stands in, and not its own code.
            if ($rule->action === PaymentRoutingRule::ACTION_HIDE && !$rule->namesAnAmount() && $rule->storefrontMatches($storefront) && $rule->currencyMatches($currency) && $rule->channelMatches($channel) && $rule->countryMatches($country) && in_array($rule->gateway_code, $available, true)) {
                $hidden[$rule->gateway_code] = true;
            }
        }

        return array_values(array_filter($available, static fn ($gateway) => !isset($hidden[$gateway])));
    }

    /**
     * Apply the storefront judgement to gateway MODELS, keeping the caller's own models.
     *
     * @return \Illuminate\Support\Collection
     */
    public function applyToModelsForStorefront($models, string $storefront, string $codeAttribute = 'key_name')
    {
        $models = collect($models);
        if ($models->isEmpty()) {
            return $models;
        }

        $kept = $this->resolveForStorefront($models->pluck($codeAttribute)->filter()->values()->all(), $storefront);
        return $this->inTheOrderOf(codes: $kept, models: $models, codeAttribute: $codeAttribute);
    }

    /**
     * Is this gateway hidden for an order of this amount going to this destination?
     *
     * The payment START asks this. A customer who was offered a method before a rule was written, or
     * who posts the method straight to the payment route, would otherwise be handed to a gateway the
     * rules say must not take this order -- and the money would move before anything noticed. Only a
     * gateway the platform offers at all is judged: whether an unknown gateway may start a payment is
     * a different question, answered elsewhere, and this must not quietly take it over.
     */
    public function hides(string $gateway, array $availableGateways, float $amount = 0.0, ?string $country = null): bool
    {
        if (!in_array($gateway, $availableGateways, true)) {
            return false;
        }

        return !in_array($gateway, $this->resolve($availableGateways, $amount, $country), true);
    }

    /**
     * The storefront this request is being served from, or null for a panel, a seller API, a queue or a
     * console command -- and null while storefronts are off, which is every installation until the
     * decision to switch them on is taken.
     *
     * A rule bound to a storefront acts only in that storefront, so null means such a rule acts nowhere:
     * a caller that sees every market must not be narrowed by a rule belonging to one of them. Read from
     * the request rather than taken as an argument, because which shop is being served is a property of
     * the request and of nothing a caller could usefully pass -- the same reason the ledger attribution
     * reads it the same way.
     */
    private function storefrontBeingServed(): ?string
    {
        return StorefrontCatalog::storefront();
    }

    /**
     * The rows of these gateways, in this order. Two rows of one gateway both stay: which of them takes the money is chosen elsewhere, and dropping one
     * here would have been that choice, made by the order of a table.
     */
    private function inTheOrderOf(array $codes, Collection $models, string $codeAttribute): Collection
    {
        $byCode = $models->groupBy($codeAttribute);

        return collect($codes)->flatMap(static fn (string $code): Collection => $byCode->get($code, collect()))->values();
    }

    private function currencyInForce(): ?string
    {
        $currencies = app(StorefrontCurrency::class);

        return $currencies->currencyCodeInForce() ?? $currencies->platformCurrencyCode();
    }

    /** The active rules in the order they are judged. Every one of them, whoever asks: a rule an employee may not read still governs the checkout. */
    private function activeRules()
    {
        return PaymentRoutingRule::withoutGlobalScope(StaffCountryPaymentRoutingScope::class)->where('status', PaymentRoutingRule::STATUS_ACTIVE)->orderBy('priority')->orderBy('id')->get();
    }

    /** The active rules, for display. */
    public function rules()
    {
        if (!Schema::hasTable('payment_routing_rules')) {
            return collect();
        }

        return PaymentRoutingRule::orderBy('priority')->orderBy('id')->get();
    }
}
