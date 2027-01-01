<?php

namespace App\Services\Payments\Engine\Settings;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Routing\AssignmentRank;
use App\Services\Payments\Engine\Routing\WhatIsKnown;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;

/**
 * Says why a document cannot be settings (docs/payments/PROGRAM.md, rules 2 and 4). It refuses what could never be chosen rightly: two assignments that
 * come out alike, an account of another gateway, a payment whose shop could not be told. What only waits, an account to be verified or a mandate to be
 * approved, is no mistake in a document and is said by the choice.
 */
#[Singleton]
final class ChecksSettings
{
    /** As many as the table keeps, and the smallest unit of any currency here. */
    private const DECIMALS = 3;

    public function __construct(private readonly PaymentConnectors $connectors, private readonly SettingsDocument $documents, private readonly MerchantAccounts $accounts, private readonly ChecksWays $ways)
    {
    }

    /**
     * @param array{accounts: list<array<string, mixed>>, assignments: list<array<string, mixed>>, offers: list<array<string, mixed>>} $document
     * @return list<SettingsProblem>
     */
    public function problems(array $document): array
    {
        $assignments = $this->documents->assignmentsOf(document: $document);
        $accounts = PaymentGatewayAccount::query()->whereKey($assignments->pluck('account_id')->unique()->all())->get()->keyBy('id');
        $assignments->each(static fn (PaymentAccountAssignment $one): PaymentAccountAssignment => $one->setRelation('account', $accounts->get($one->account_id)));
        $problems = [
            ...$this->doubled(rows: $document['assignments'], key: SettingsDocument::ASSIGNMENT_KEY, part: 'assignments'),
            ...$this->doubled(rows: $document['offers'], key: SettingsDocument::OFFER_KEY, part: 'offers'),
            ...$this->doubled(rows: $document['accounts'], key: SettingsDocument::ACCOUNT_KEY, part: 'accounts'),
            ...$this->doubled(rows: $document['ways'], key: SettingsDocument::WAY_KEY, part: 'ways'),
            ...$this->doubled(rows: $document['places'], key: SettingsDocument::PLACE_KEY, part: 'places'),
            ...$this->ofTheAccounts(rows: $document['accounts']),
            ...$this->ways->problems(document: $document, assignments: $assignments),
        ];
        $sound = $assignments->filter(function (PaymentAccountAssignment $assignment, int $at) use ($accounts, &$problems): bool {
            $words = $this->whyNot(assignment: $assignment, account: $accounts->get($assignment->account_id));
            if ($words !== null) {
                $problems[] = new SettingsProblem(words: $words, rows: ["assignments.$at"], gateway: $assignment->gateway, market: $assignment->market);
            }

            return $words === null;
        });
        foreach ($document['offers'] as $at => $offer) {
            $words = $this->whyNoOffer(offer: $offer);
            if ($words !== null) {
                $problems[] = new SettingsProblem(words: $words, rows: ["offers.$at"], gateway: $offer['gateway'], market: $offer['market']);
            }
        }

        return [...$problems, ...$this->alike(assignments: $sound->filter(static fn (PaymentAccountAssignment $one): bool => $one->is_on), accounts: $accounts, ways: $this->documents->waysOf(document: $document))];
    }

    /** @param list<array{account_id: int, is_on: bool}> $rows @return list<SettingsProblem> */
    private function ofTheAccounts(array $rows): array
    {
        $accounts = PaymentGatewayAccount::query()->findMany(array_column($rows, 'account_id'))->keyBy('id');
        $problems = [];
        foreach ($rows as $at => $row) {
            $account = $accounts->get($row['account_id']);
            $words = match (true) {
                $account === null || !$account->isGovernedByAssignments() => 'choose_an_account_that_can_serve_several_shops',
                !$row['is_on'] => null,
                default => $this->whyItCannotBeOn(account: $account),
            };
            if ($words !== null) {
                $problems[] = new SettingsProblem(words: $words, rows: ["accounts.$at"], gateway: $account?->gateway, market: null);
            }
        }

        return $problems;
    }

    private function whyItCannotBeOn(PaymentGatewayAccount $account): ?string
    {
        $why = $this->accounts->whyNothingIsSent(account: $account);

        return $why === null ? null : MerchantAccounts::inWords(why: $why);
    }

    private function whyNot(PaymentAccountAssignment $assignment, ?PaymentGatewayAccount $account): ?string
    {
        $gateway = $this->connectors->describe($assignment->gateway);

        return match (true) {
            $account === null || ($assignment->is_on && !$account->isGovernedByAssignments()) => 'choose_an_account_that_can_serve_several_shops',
            $gateway === null || $gateway->key !== $assignment->gateway || $account->gateway !== $assignment->gateway => 'this_account_is_of_another_gateway',
            $assignment->market === '' || preg_match('/^[A-Z]{3}$/', $assignment->currency) !== 1 => 'choose_the_shop_and_the_currency',
            !self::isABand(from: $assignment->getAttributes()['min_amount'] ?? null, to: $assignment->getAttributes()['max_amount'] ?? null) => 'the_amounts_from_and_to_are_not_right',
            $assignment->starts_at !== null && $assignment->ends_at !== null && $assignment->ends_at <= $assignment->starts_at => 'it_ends_before_it_starts',
            array_filter($assignment->channels, static fn (string $channel): bool => PaymentChannel::tryFrom($channel) === null) !== [] => 'choose_where_it_is_offered',
            array_filter($assignment->order_countries ?? [], static fn (string $code): bool => preg_match('/^[A-Z]{2}$/', $code) !== 1) !== [] => 'name_the_countries_by_their_two_letters',
            !$assignment->is_on => null,
            $assignment->channels === [] => 'choose_where_it_is_offered',
            $this->opensNothing(assignment: $assignment, gateway: $gateway) => 'choose_a_way_to_pay_this_gateway_has',
            $gateway->currencies !== null && !isset($gateway->currencies[$assignment->currency]) => 'this_gateway_does_not_take_this_currency',
            $account->is_shared_outside && !$gateway->tellsOurReference => 'a_shared_account_needs_a_gateway_that_tells_whose_payment_it_is',
            default => null,
        };
    }

    public static function isABand(mixed $from, mixed $to): bool
    {
        try {
            $from = BigDecimal::of($from ?? 0);

            $isStoredAsWritten = $from->getScale() <= self::DECIMALS && ($to === null || BigDecimal::of($to)->getScale() <= self::DECIMALS);

            return $isStoredAsWritten && !$from->isNegative() && ($to === null || BigDecimal::of($to)->isGreaterThanOrEqualTo($from));
        } catch (MathException) {
            return false;
        }
    }

    private function opensNothing(PaymentAccountAssignment $assignment, GatewayDescription $gateway): bool
    {
        $has = array_map(static fn (PaymentMethodKind $way): string => $way->value, $gateway->methods);

        return $assignment->methods === [] || array_diff($assignment->methods, $has) !== [];
    }

    /** @param array<string, mixed> $offer */
    private function whyNoOffer(array $offer): ?string
    {
        return match (true) {
            $this->connectors->describe($offer['gateway'])?->key !== $offer['gateway'] => 'no_payment_can_be_started_with_this_gateway',
            $offer['channel'] !== '' && PaymentChannel::tryFrom($offer['channel']) === null => 'choose_where_it_is_offered',
            !in_array($offer['environment'], [null, 'test', 'live'], true) => 'choose_test_or_live',
            default => null,
        };
    }

    /** @param list<array<string, mixed>> $rows @param list<string> $key @return list<SettingsProblem> */
    private function doubled(array $rows, array $key, string $part): array
    {
        $places = [];
        foreach ($rows as $at => $row) {
            $places[SettingsDocument::nameOf(row: $row, key: $key)][] = "$part.$at";
        }

        return array_values(array_map(
            static fn (array $twice): SettingsProblem => new SettingsProblem(words: 'the_same_line_is_written_twice', rows: $twice),
            array_filter($places, static fn (array $at): bool => count($at) > 1),
        ));
    }

    /**
     * @param Collection<int, PaymentAccountAssignment> $assignments
     * @param Collection<int, PaymentGatewayAccount> $accounts
     * @param Collection<int, PaymentAccountWay> $ways
     * @return list<SettingsProblem>
     */
    private function alike(Collection $assignments, Collection $accounts, Collection $ways): array
    {
        $known = new WhatIsKnown(mandated: [], ask: static fn (): array => [], askWays: static fn (): Collection => $ways, at: now());
        $problems = [];
        foreach ($assignments->groupBy(static fn (PaymentAccountAssignment $one): string => "$one->gateway|$one->market|$one->company_id|$one->currency", preserveKeys: true) as $group) {
            foreach ($group as $at => $one) {
                foreach ($group as $place => $other) {
                    $haveOneMode = $accounts->get($one->account_id)->environment === $accounts->get($other->account_id)->environment;
                    if ($at < $place && $haveOneMode && AssignmentRank::areAlike(one: $one, other: $other, ways: $known->waysOf($one), otherWays: $known->waysOf($other))) {
                        $problems[] = new SettingsProblem('two_accounts_would_take_the_same_payment', ["assignments.$at", "assignments.$place"], $one->gateway, $one->market);
                    }
                }
            }
        }

        return $problems;
    }
}
