<?php

namespace App\Models;

use App\Models\Scopes\StaffCountryPaymentRoutingScope;
use App\Services\Address\AddressCountry;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;

/**
 * A payment gateway routing rule (Phase 3, Stage E).
 */
class PaymentRoutingRule extends Model
{
    public const ACTION_HIDE = 'hide';
    public const ACTION_PREFER = 'prefer';
    public const STATUS_ACTIVE = 'active';

    protected $fillable = [
        'name', 'gateway_code', 'action', 'min_amount', 'max_amount', 'currency_code', 'country', 'storefront', 'priority', 'status', 'created_by', 'for_currency', 'channel',
    ];

    // Three places, which is what the column holds: the dinars and the Omani rial have three (d:614).
    protected $casts = [
        'min_amount' => 'decimal:3',
        'max_amount' => 'decimal:3',
        'priority' => 'integer',
        'created_by' => 'integer',
    ];

    public function namesACurrency(): bool
    {
        return trim((string) $this->for_currency) !== '';
    }

    /** A rule that names a currency acts on orders of that currency, and nowhere where nobody knows which it is. */
    public function currencyMatches(?string $currency): bool
    {
        return !$this->namesACurrency() || strcasecmp(trim((string) $this->for_currency), trim((string) $currency)) === 0;
    }

    /** The same for the channel: the website, one of the apps, a pay link or the till. */
    public function channelMatches(?string $channel): bool
    {
        return trim((string) $this->channel) === '' || $this->channel === $channel;
    }

    /**
     * Does this rule's conditions match the given order context?
     *
     * @param BigDecimal|null $amount what the order comes to in the currency of this rule's limits, or null where it is counted in another
     */
    public function matches(?BigDecimal $amount, ?string $country, ?string $storefront = null): bool
    {
        return $this->amountMatches($amount) && $this->storefrontMatches($storefront) && $this->countryMatches($country);
    }

    /** Does this rule act on orders of some amounts only? */
    public function namesAnAmount(): bool
    {
        return $this->min_amount !== null || $this->max_amount !== null;
    }

    /**
     * Is the order inside this rule's two limits, both of them included? A rule that names neither covers every amount.
     *
     * An order that is not counted in the limits' currency is not inside them: 100 riyals and 100 dinars are not one limit, and a rule that acted
     * on such an order would take a way of paying from a customer on a figure nobody compared (d:614).
     */
    private function amountMatches(?BigDecimal $amount): bool
    {
        if (!$this->namesAnAmount()) {
            return true;
        }

        return $amount !== null
            && ($this->min_amount === null || $amount->isGreaterThanOrEqualTo($this->min_amount))
            && ($this->max_amount === null || $amount->isLessThanOrEqualTo($this->max_amount));
    }

    /**
     * Does this rule's storefront condition cover the shop being served? A rule naming no storefront
     * covers every shop, which is how every rule written before the column existed behaved.
     *
     * THE STOREFRONT IS NOT THE DESTINATION. `country` is where the parcel goes; this is which shop the
     * rule governs. On one market the two always agreed and there was nothing to tell apart; on six,
     * "not in the Kuwaiti shop" and "not for orders delivered to Kuwait" are different rules and an
     * operator could previously only write the second.
     *
     * A rule that names a storefront acts in that storefront and nowhere else -- including nowhere at
     * all when no storefront is being served, which is a panel, a seller API or a console command. Such
     * a caller sees every market, so a rule belonging to one of them must not narrow what it is shown.
     */
    public function storefrontMatches(?string $storefront): bool
    {
        if ($this->storefront === null || trim((string) $this->storefront) === '') {
            return true;
        }

        if ($storefront === null || trim($storefront) === '') {
            return false;
        }

        // Resolved to ISO on both sides, for the reason countryMatches() gives below: the two sides are
        // written in different places, and the engine's own collation must not be what decides a rule.
        $rule = AddressCountry::anyCountryIsoCode($this->storefront);
        $served = AddressCountry::anyCountryIsoCode($storefront);

        if ($rule !== null && $served !== null) {
            return $rule === $served;
        }

        return mb_strtolower(trim((string) $this->storefront)) === mb_strtolower(trim($storefront));
    }

    /** Does this rule's country condition cover this destination? A rule naming no country covers every destination. */
    public function countryMatches(?string $country): bool
    {
        if ($this->country === null || trim($this->country) === '') {
            return true;
        }

        /*
         * BY ISO CODE, NOT BY TEXT. The two sides are written by different people in different places:
         * the destination comes from the address book, which has always held the English name, or from
         * an older client that sends a code; the rule's country is typed by hand into an admin form
         * that accepts anything. Comparing the strings meant a rule saying "Kuwait" never matched a
         * destination of "KW", and one saying "KSA" never matched "Saudi Arabia" -- so a rule an
         * operator wrote to stop a gateway in one market quietly did nothing, which is the worst way
         * for a rule to fail.
         *
         * When EITHER side names no country that can be recognised, the codes cannot decide it and the
         * text comparison is kept, exactly as it behaved before. Treating an unrecognised rule as
         * matching nothing would switch off a rule somebody wrote; treating it as matching everything
         * would hide a gateway in every market. Keeping today's answer is the only change-free option.
         */
        $ruleCountry = AddressCountry::anyCountryIsoCode($this->country);
        $destination = AddressCountry::anyCountryIsoCode($country);

        if ($ruleCountry !== null && $destination !== null) {
            return $ruleCountry === $destination;
        }

        return mb_strtolower(trim($this->country)) === mb_strtolower(trim((string) $country));
    }

    /**
     * A restricted employee reads the rules of their own markets and the ones that govern every market (GCC-14c; D2-06).
     *
     * The guard refuses them the WRITES on another market's rule and on a rule that governs all six; this is the listing beside those
     * buttons, which a screen has to narrow as well -- a page that prints a Kuwaiti rule's gateway, band and priority while its buttons
     * refuse to touch it is a half-closed gate that reads as closed.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope(new StaffCountryPaymentRoutingScope());
    }

    /** A rule that names no amount band, no country, no storefront, no currency and no channel, so it applies wherever it is read. */
    public function appliesEverywhere(): bool
    {
        return !$this->namesAnAmount()
            && trim((string) $this->for_currency) === ''
            && trim((string) $this->channel) === ''
            && ($this->country === null || trim($this->country) === '')
            && ($this->storefront === null || trim((string) $this->storefront) === '');
    }
}
