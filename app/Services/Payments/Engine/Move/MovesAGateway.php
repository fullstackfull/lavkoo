<?php

namespace App\Services\Payments\Engine\Move;

use App\Enums\Payments\AccountStanding;
use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayMove;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Routing\GovernedMarkets;
use App\Services\Payments\Engine\Routing\OldWay;
use App\Services\Payments\Engine\Routing\WhatAnAccountOpens;
use App\Services\Payments\Engine\Routing\WhatCanStart;
use App\Services\Payments\Engine\Sellers\CollectionMandates;
use App\Services\Payments\Engine\Sellers\WhoSells;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Storefront\StorefrontCurrency;
use Closure;
use DomainException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/**
 * Moves a gateway of one market from the settings before the engine to assignments, and back (docs/payments/PROGRAM.md, rule 11).
 *
 * The account a country has keeps its row, its keys and its number, because the payments it took point at it; it only becomes one that assignments govern.
 * Keys that all shops share are copied into an account once, and the next market that used them is given that same account. Where something is not plain,
 * nothing is done and the gateway goes on as it was. Moving twice is moving once.
 */
#[Singleton]
final class MovesAGateway
{
    /** What a person says with the move where the old account did not, and the country its company is of. */
    private const SAID_BY_THE_MOVE = ['storefront_country', 'legal_entity_id', 'region', 'external_merchant'];

    public function __construct(
        private readonly PaymentConnectors $connectors,
        private readonly GovernedMarkets $governed,
        private readonly OldWay $oldWay,
        private readonly OldSettings $oldSettings,
        private readonly WhoSells $sellers,
        private readonly CollectionMandates $mandates,
        private readonly MerchantAccounts $accounts,
        private readonly GatewayAccountSecrets $secrets,
        private readonly GatewayAccountRegistry $registry,
        private readonly SettingsVersions $versions,
        private readonly SettingsDocument $documents,
        private readonly StorefrontCurrency $currencies,
        private readonly WhatCanStart $starts,
        private readonly WhatAnAccountOpens $accountOpens,
    ) {
    }

    /** What moving would do, with nothing written. */
    public function plan(MoveAsked $asked): MovePlan
    {
        $gateway = $this->governed->keyOf(gateway: $asked->gateway);
        $market = strtoupper($asked->market);
        $environment = $this->oldSettings->environment(gateway: $gateway);
        $plan = static fn (string $from, mixed ...$more): MovePlan => new MovePlan(...['gateway' => $gateway, 'market' => $market, 'from' => $from, 'environment' => $environment, ...$more]);
        if ($this->governed->governs(gateway: $gateway, market: $market)) {
            return $plan(MovePlan::FROM_NOTHING, isMoved: true);
        }
        $description = $this->connectors->describe($gateway);
        if ($description === null || !$this->starts->canStart(gateway: $gateway) || !$description->can(PaymentCapability::SEVERAL_ACCOUNTS)) {
            return $plan(MovePlan::FROM_NOTHING, problems: ['this_gateway_cannot_serve_several_shops_yet']);
        }
        $currency = $this->currencies->currencyOfSales(country: $market)?->code;
        $company = $this->sellers->in(market: $market);
        $problems = array_keys(array_filter(['say_first_who_sells_in_this_shop' => $company === null, 'this_shop_takes_no_one_currency_so_write_its_assignments_by_hand' => $currency === null]));
        if ($problems !== []) {
            return $plan(MovePlan::FROM_NOTHING, problems: $problems);
        }
        $context = new PaymentContext(market: $market, company: $company, currency: $currency, amount: null, channel: PaymentChannel::WEB);
        if (!in_array($gateway, $this->oldWay->gateways(context: $context), true)) {
            return $plan(MovePlan::FROM_NOTHING, currency: $currency, company: $company);
        }
        $opens = [
            'currency' => $currency,
            'company' => $company,
            'channels' => array_column(PaymentChannel::cases(), 'value'),
            'methods' => array_map(static fn (PaymentMethodKind $way): string => $way->value, $description->methods),
        ];
        $account = $this->oldSettings->accountOf(gateway: $gateway, market: $market);

        return $account === null
            ? $plan(MovePlan::FROM_THE_SHARED_SETTINGS, ...$opens, ...$this->ofTheSharedKeys(asked: $asked, gateway: $description, company: $company, environment: $environment))
            : $plan(MovePlan::FROM_AN_ACCOUNT, ...$opens, ...$this->ofAnAccount(account: $account, asked: $asked, gateway: $description, company: $company, market: $market));
    }

    /**
     * @throws DomainException with the first problem of the plan, where it has one
     */
    public function move(MoveAsked $asked, ?int $by): PaymentGatewayMove
    {
        return $this->whole(function () use ($asked, $by): PaymentGatewayMove {
            $gateway = $this->governed->keyOf(gateway: $asked->gateway);
            $move = $this->rowOf(gateway: $gateway, market: strtoupper($asked->market));
            $plan = $this->plan(asked: $asked);
            if ($plan->isMoved) {
                return $move;
            }
            if ($plan->problems !== []) {
                throw new DomainException($plan->problems[0]);
            }
            $was = $plan->from === MovePlan::FROM_AN_ACCOUNT
                ? PaymentGatewayAccount::query()->lockForUpdate()->findOrFail($plan->accountId)->only(self::SAID_BY_THE_MOVE)
                : [];
            $account = $this->accountFor(plan: $plan, by: $by);
            $move->forceFill([
                'is_governed' => true, 'moved_by' => $by, 'moved_at' => now(), 'taken_back_by' => null, 'taken_back_at' => null,
                'made' => $account === null ? ['from' => $plan->from] : ['from' => $plan->from, 'account_id' => $account->id, 'environment' => $plan->environment, 'was' => $was],
            ])->save();
            if ($account !== null) {
                $this->publishWith(plan: $plan, account: $account, by: $by);
            }

            return $move;
        });
    }

    /**
     * Back to the settings as they were. Every attempt keeps its account and is read, settled and given back through it; an account that was made for the
     * move stays for them and takes nothing new.
     *
     * @throws DomainException
     */
    public function takeBack(string $gateway, string $market, ?int $by): PaymentGatewayMove
    {
        return $this->whole(function () use ($gateway, $market, $by): PaymentGatewayMove {
            $move = PaymentGatewayMove::query()->lockForUpdate()
                ->where(['gateway' => $this->governed->keyOf(gateway: $gateway), 'market' => strtoupper($market), 'is_governed' => true])->first();
            if ($move === null) {
                throw new DomainException('this_gateway_was_not_moved_in_this_shop');
            }
            $document = $this->documents->inForce();
            $isOfThisMove = static fn (array $row): bool => $row['gateway'] === $move->gateway && $row['market'] === $move->market;
            $left = [
                ...$document,
                'assignments' => array_values(array_filter($document['assignments'], static fn (array $row): bool => !$isOfThisMove($row))),
                'offers' => array_values(array_filter($document['offers'], static fn (array $row): bool => !$isOfThisMove($row))),
            ];
            if (($move->made['from'] ?? null) === MovePlan::FROM_AN_ACCOUNT) {
                $id = (int) $move->made['account_id'];
                if (array_filter($left['assignments'], static fn (array $row): bool => $row['account_id'] === $id && $row['is_on']) !== []) {
                    throw new DomainException('this_account_serves_other_shops_now_so_take_those_back_first');
                }
            }
            if ($left !== $document) {
                $this->versions->publish(draft: $this->versions->draft(by: $by, document: $left), by: $by, note: translate('taken_back_to_the_settings_before'));
            }
            if (isset($id)) {
                $this->giveItsCountryBack(accountId: $id, was: $move->made['was'] ?? []);
            }
            $move->forceFill(['is_governed' => false, 'taken_back_by' => $by, 'taken_back_at' => now()])->save();

            return $move;
        });
    }

    /** @return array<string, mixed> */
    private function ofAnAccount(PaymentGatewayAccount $account, MoveAsked $asked, GatewayDescription $gateway, int $company, string $market): array
    {
        $owner = $account->legal_entity_id ?? ($company === PaymentContext::THE_SHOP_ITSELF ? $company : $asked->owner);
        $region = $account->region ?? $asked->region;
        $isMandated = $owner === null || $owner === $company || $this->mandates->accountsThatCollectFor(companyId: $company, market: $market, at: now())->contains($account->id);

        $why = $this->accounts->whyNothingIsSent(account: $account);

        return ['accountId' => (int) $account->id, 'owner' => $owner, 'region' => $region, 'merchant' => $account->external_merchant ?? $asked->merchant, 'problems' => array_keys(array_filter([
            'say_whose_merchant_account_this_is' => $owner === null,
            'another_company_owns_this_account_and_nobody_approved_that_it_collects' => !$isMandated,
            'a_payment_needs_keys_this_account_does_not_hold' => $why === ExclusionReason::MISSING_CREDENTIALS,
            AccountStanding::ADDRESS_IS_MISSING->value => $why === ExclusionReason::ADDRESS_OF_THE_CONTRACT,
            AccountStanding::TERMINAL_NOT_RECORDED->value => $why === ExclusionReason::TERMINAL_NOT_RECORDED,
            'say_the_region_of_this_account' => $this->hasNoRegion(gateway: $gateway, region: $region),
        ]))];
    }

    /** @return array<string, mixed> */
    private function ofTheSharedKeys(MoveAsked $asked, GatewayDescription $gateway, int $company, string $environment): array
    {
        $keys = $this->oldSettings->sharedKeys(gateway: $gateway);
        $needed = array_column(array_filter($gateway->fields, static fn (CredentialField $field): bool => $field->isRequired), 'name');
        $made = $this->madeOfTheSharedKeys(gateway: $gateway->key, environment: $environment);
        $owner = $made === null ? ($company === PaymentContext::THE_SHOP_ITSELF ? $company : $asked->owner) : (int) $made->legal_entity_id;
        $region = $made?->region ?? $asked->region;

        return [
            'accountId' => $made?->id, 'owner' => $owner, 'region' => $region, 'merchant' => $made?->external_merchant ?? $asked->merchant, 'secrets' => $keys,
            'problems' => array_keys(array_filter([
                'a_payment_needs_keys_the_shared_settings_do_not_hold' => $needed === [] || array_diff($needed, array_keys($keys)) !== [],
                'the_shared_keys_changed_since_an_account_was_made_of_them' => $made !== null && $this->secrets->replacedBy(account: $made, secrets: $keys) !== [],
                'say_whose_merchant_account_this_is' => $owner === null,
                'another_company_owns_this_account_and_nobody_approved_that_it_collects' => $owner !== null && $owner !== $company
                    && ($made === null || !$this->mandates->accountsThatCollectFor(companyId: $company, market: strtoupper($asked->market), at: now())->contains($made->id)),
                'say_the_region_of_this_account' => $this->hasNoRegion(gateway: $gateway, region: $region),
            ])),
        ];
    }

    private function hasNoRegion(GatewayDescription $gateway, ?string $region): bool
    {
        return $gateway->regions !== [] && !isset($gateway->regions[$region]);
    }

    private function madeOfTheSharedKeys(string $gateway, string $environment): ?PaymentGatewayAccount
    {
        $made = PaymentGatewayMove::query()->where('gateway', $gateway)->orderBy('id')->get()
            ->first(static fn (PaymentGatewayMove $move): bool => ($move->made['from'] ?? null) === MovePlan::FROM_THE_SHARED_SETTINGS && $move->made['environment'] === $environment);

        return $made === null ? null : PaymentGatewayAccount::query()->find($made->made['account_id']);
    }

    /** It took payments until this moment, so the person who moves it says with it that it works, and a check of its keys is not asked for again. */
    private function accountFor(MovePlan $plan, ?int $by): ?PaymentGatewayAccount
    {
        if ($plan->from === MovePlan::FROM_NOTHING) {
            return null;
        }
        if ($plan->accountId === null) {
            $account = $this->accounts->add(
                gateway: $plan->gateway,
                environment: $plan->environment,
                country: $plan->market,
                companyId: $plan->owner,
                externalMerchant: $plan->merchant,
                secrets: $plan->secrets(),
                facts: ['region' => $plan->region, 'label' => translate('from_the_shared_settings')],
            );
        } else {
            $account = PaymentGatewayAccount::query()->lockForUpdate()->findOrFail($plan->accountId);
            $account->forceFill([
                'governed_by_assignments' => true, 'in_use' => null, 'region' => $plan->region, 'external_merchant' => $plan->merchant,
                'legal_entity_id' => $plan->owner ?: null,
            ])->save();
        }

        return $this->accounts->switch(account: $account->verified_at === null ? $this->accounts->verify(account: $account, by: $by) : $account, on: true);
    }

    /** @param array<string, mixed> $was what the move filled in, as it stood before */
    private function giveItsCountryBack(int $accountId, array $was): void
    {
        $account = PaymentGatewayAccount::query()->lockForUpdate()->findOrFail($accountId);
        $isTaken = PaymentGatewayAccount::query()
            ->where(['storefront_country' => $account->storefront_country, 'gateway' => $account->gateway, 'environment' => $account->environment, 'in_use' => true])
            ->exists();
        if ($isTaken) {
            throw new DomainException('another_account_took_the_place_of_this_one');
        }
        $account->forceFill([...$was, 'governed_by_assignments' => false, 'in_use' => true])->save();
    }

    /** Lines a person wrote for this gateway and market before it was moved stay as they wrote them. */
    private function publishWith(MovePlan $plan, PaymentGatewayAccount $account, ?int $by): void
    {
        $document = $this->documents->inForce();
        $line = [
            'account_id' => $account->id, 'gateway' => $plan->gateway, 'market' => $plan->market, 'company_id' => $plan->company, 'currency' => $plan->currency,
            'channels' => $plan->channels, 'methods' => $this->thoseItCanOpen(plan: $plan, account: $account), 'is_on' => true,
        ];
        $name = SettingsDocument::nameOf(row: $line, key: SettingsDocument::ASSIGNMENT_KEY);
        $document['assignments'] = [
            ...array_filter($document['assignments'], static fn (array $row): bool => $row['is_on'] || SettingsDocument::nameOf(row: $row, key: SettingsDocument::ASSIGNMENT_KEY) !== $name),
        ];
        if (!in_array($name, array_map(static fn (array $row): string => SettingsDocument::nameOf(row: $row, key: SettingsDocument::ASSIGNMENT_KEY), $document['assignments']), true)) {
            $document['assignments'][] = $line;
        }
        $isOffered = array_filter(
            $document['offers'],
            static fn (array $row): bool => $row['gateway'] === $plan->gateway && $row['market'] === $plan->market && $row['currency'] === '' && $row['channel'] === '',
        ) !== [];
        if (!$isOffered) {
            $document['offers'][] = ['gateway' => $plan->gateway, 'market' => $plan->market, 'is_on' => true, 'environment' => $plan->environment];
        }
        $this->versions->publish(draft: $this->versions->draft(by: $by, document: $document), by: $by, note: translate('moved_from_the_settings_before'));
    }

    /** @return list<string> without the ways the account has no number for, which could not be published */
    private function thoseItCanOpen(MovePlan $plan, PaymentGatewayAccount $account): array
    {
        $open = array_map(static fn (string $kind): ChosenWay => new ChosenWay(kind: PaymentMethodKind::from($kind)), $plan->methods);

        return array_values(array_diff($plan->methods, array_keys($this->accountOpens->whyNotOpen(account: $account, currency: $plan->currency, open: $open))));
    }

    private function rowOf(string $gateway, string $market): PaymentGatewayMove
    {
        PaymentGatewayMove::query()->insertOrIgnore(['gateway' => $gateway, 'market' => $market, 'is_governed' => false, 'created_at' => now(), 'updated_at' => now()]);

        return PaymentGatewayMove::query()->lockForUpdate()->where(['gateway' => $gateway, 'market' => $market])->firstOrFail();
    }

    /** All of it or nothing, and whatever was remembered of an account is asked again either way. */
    private function whole(Closure $act): PaymentGatewayMove
    {
        try {
            return DB::transaction($act);
        } finally {
            $this->registry->flush();
        }
    }
}
