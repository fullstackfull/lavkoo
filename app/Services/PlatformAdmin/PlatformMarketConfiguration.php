<?php

namespace App\Services\PlatformAdmin;

use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooConnections;
use App\Services\Storefront\StorefrontLegalReadiness;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Theme\StorefrontThemeReadiness;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What ONE market is CONFIGURED to be (L-13): its own settings and activation state, the campaigns that are its, the legal texts it has published, the
 * theme its pages render from, how a customer of it reaches support, and whether its marketplace and accounting integrations are wired.
 *
 * **Every answer is read from the code that decides it, never worked out a second time here.** The activation state is `StorefrontLifecycle`'s own
 * record, the legal verdict is `StorefrontLegalReadiness`, the theme verdict is `StorefrontThemeReadiness`, which rows belong to a market is
 * `StorefrontMarketRows`, and the books a market's figures go to are `OdooConnections`. A drill-down that recomputed any of them would eventually
 * disagree with the thing it describes, and the operator would have no way of telling which half was lying.
 *
 * **An absent table and an empty one are different facts, and both are said.** Most of what this answers is optional: the campaign table may not carry a
 * market, the legal texts may not have been migrated, the channel accounts may not exist on this installation at all. Each block carries `recorded`,
 * and an unrecorded block's figures are null -- never zero, which would read as "this market has none" when the truth is "nothing here is kept per
 * market".
 *
 * **Nothing a person wrote, and no person.** Not the operator who paused a market, not a support address a customer would write to, not the credentials
 * of an integration. What personal data a list of this API may show is an open owner decision (L-13), and a configuration read needs none of it to say
 * whether a market is set up.
 */
#[Scoped]
final class PlatformMarketConfiguration
{
    /** What a block says when the installation does not keep that kind of record at all. */
    public const NOT_RECORDED = 'not_recorded';

    /** What the campaigns block says while the table is there and carries no market: one set of campaigns serves the whole platform. */
    public const ONE_SET_FOR_THE_PLATFORM = 'campaigns_are_not_kept_per_market_so_every_market_reads_the_one_set';

    /** What the support block says: this platform's help desk is one desk, and no market has one of its own. */
    public const SUPPORT_IS_NOT_PER_MARKET = 'customer_service_is_not_kept_per_market_on_this_installation';

    private const CAMPAIGN_TABLE = 'coupons';

    private const CHANNEL_ACCOUNT_TABLE = 'sales_channel_accounts';

    public function __construct(
        private readonly PlatformMarkets $markets,
        private readonly PlatformLegalEntities $entities,
        private readonly StorefrontMarketRows $rows,
        private readonly StorefrontLegalReadiness $legalReadiness,
        private readonly StorefrontThemeReadiness $themeReadiness,
        private readonly StorefrontLifecycle $lifecycle,
        private readonly OdooConnections $accounting,
    ) {
    }

    /** @return array<string, mixed> */
    public function of(string $market): array
    {
        return [
            'settings' => $this->settingsOf(market: $market),
            'campaigns' => $this->campaignsOf(market: $market),
            'policies' => $this->policiesOf(market: $market),
            'theme' => $this->themeOf(market: $market),
            'customer_service' => ['recorded' => false, 'reason' => self::SUPPORT_IS_NOT_PER_MARKET],
            'integrations' => [
                'marketplace' => $this->marketplaceOf(market: $market),
                'accounting' => $this->accountingOf(market: $market),
            ],
        ];
    }

    /**
     * The market's own configuration, and the activation state the lifecycle recorded for it.
     *
     * `changed_by` and the customer message of a pause are deliberately left out of the state: one names a person and the other is text written for
     * shoppers, and neither is needed to say whether a market is selling.
     *
     * @return array<string, mixed>
     */
    private function settingsOf(string $market): array
    {
        $configured = $this->markets->all()[$market] ?? null;
        $status = $this->lifecycle->statusOf($market);

        return [
            'path' => $configured['path'] ?? null,
            'currency' => $configured['currency'] ?? null,
            'active' => $configured['active'] ?? false,
            'storefronts_enabled' => $this->markets->storefrontsEnabled(),
            'legal_entity' => $this->entities->of(market: $market),
            'lifecycle' => [
                'state' => $status['state'] ?? null,
                'stop_mode' => $status['mode'] ?? null,
                'changed_at' => $status['changed_at'] ?? null,
                'implicit' => $status['implicit'] ?? null,
            ],
        ];
    }

    /**
     * The campaigns that are this market's own.
     *
     * A coupon is three numbers with no unit typed in one currency, so it may be offered only by the storefront it was typed in, and a coupon that
     * names no market is the default storefront's. The count is therefore of the rows that NAME this market -- the same rule the coupon narrowing
     * applies to a shopper's basket.
     *
     * @return array<string, mixed>
     */
    private function campaignsOf(string $market): array
    {
        if (!Schema::hasTable(self::CAMPAIGN_TABLE)) {
            return ['recorded' => false, 'kept_per_market' => false, 'coupons_of_this_market' => null, 'reason' => self::NOT_RECORDED];
        }

        if (!$this->rows->tableHasTheColumn(self::CAMPAIGN_TABLE)) {
            return ['recorded' => true, 'kept_per_market' => false, 'coupons_of_this_market' => null, 'reason' => self::ONE_SET_FOR_THE_PLATFORM];
        }

        return [
            'recorded' => true,
            'kept_per_market' => true,
            'coupons_of_this_market' => DB::table(self::CAMPAIGN_TABLE)->where(StorefrontMarketRows::COLUMN, $market)->count(),
            'reason' => null,
        ];
    }

    /**
     * Whether the market's legal texts are published and independently approved, by the selling gate's own verdict.
     *
     * `required_documents` is how many texts this market needs at all -- the document types times the locales its own configuration names -- so that a
     * market which is not ready can be told apart from one that needs nothing. A grandfathered market keeps the documents it has always had and is
     * ready without them, which is said rather than implied.
     *
     * @return array<string, mixed>
     */
    private function policiesOf(string $market): array
    {
        return [
            'legal_ready' => $this->legalReadiness->isReady($market),
            'grandfathered' => $this->legalReadiness->isGrandfathered($market),
            'required_documents' => count($this->legalReadiness->requiredPairsOf($market)),
            'next_text_takes_effect_at' => $this->legalReadiness->nextTextTakesEffectAt($market)?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    private function themeOf(string $market): array
    {
        return [
            'ready' => $this->themeReadiness->isReady($market),
            'reason' => $this->themeReadiness->reasonFor($market),
            'asked_before_a_market_may_sell' => $this->themeReadiness->isAsked(),
        ];
    }

    /**
     * Whether a marketplace this market sells through is wired, and whether anything is switched on.
     *
     * An account's market is the one it DECLARES, which is the column the storefront rule reads; an account that declares none is not this market's and
     * is not counted for it. `enabled` is counted apart from the total because an account that exists and is switched off is a market with an
     * integration nobody is using, which reads as neither connected nor absent.
     *
     * @return array<string, mixed>
     */
    private function marketplaceOf(string $market): array
    {
        if (!Schema::hasTable(self::CHANNEL_ACCOUNT_TABLE)) {
            return ['recorded' => false, 'kept_per_market' => false, 'accounts' => null, 'enabled_accounts' => null, 'reason' => self::NOT_RECORDED];
        }

        if (!$this->rows->tableHasTheColumn(self::CHANNEL_ACCOUNT_TABLE)) {
            return ['recorded' => true, 'kept_per_market' => false, 'accounts' => null, 'enabled_accounts' => null, 'reason' => self::ONE_SET_FOR_THE_PLATFORM];
        }

        $ofThisMarket = DB::table(self::CHANNEL_ACCOUNT_TABLE)->where(StorefrontMarketRows::COLUMN, $market);

        return [
            'recorded' => true,
            'kept_per_market' => true,
            'accounts' => (clone $ofThisMarket)->count(),
            'enabled_accounts' => (clone $ofThisMarket)->where('enabled', 1)->count(),
            'reason' => null,
        ];
    }

    /**
     * Which books this market's figures are drafted into: the Odoo connection of its selling company, the platform-wide one when that company has
     * none of its own, or nothing at all.
     *
     * The company is the market's, and the connection is chosen by company rather than by country, because a set of books belongs to a legal person.
     * So a market with no company recorded has no books of its own to name, however many connections the installation holds.
     *
     * @return array<string, mixed>
     */
    private function accountingOf(string $market): array
    {
        if (!Schema::hasTable(self::CHANNEL_ACCOUNT_TABLE)) {
            return ['recorded' => false, 'connected' => null, 'own_connection' => null, 'reason' => self::NOT_RECORDED];
        }

        $entityId = $this->entities->idOf(market: $market);
        $connection = $this->accounting->forEntity(entityId: $entityId);

        return [
            'recorded' => true,
            'connected' => $connection !== null,
            'own_connection' => $this->connectionBelongsTo(connection: $connection, entityId: $entityId),
            'reason' => null,
        ];
    }

    /** Whether the connection found is the company's own, or the platform-wide one standing in for it; null when there is none. */
    private function connectionBelongsTo(?SalesChannelAccount $connection, ?int $entityId): ?bool
    {
        return $connection === null ? null : $entityId !== null && (int) $connection->legal_entity_id === $entityId;
    }
}
