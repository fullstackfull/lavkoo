<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentSettingsRefusedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAccountWay;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\Settings\ChecksSettings;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Engine\Settings\SettingsProblem;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use App\Services\Payments\Engine\StartsAPayment;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\FakeConnectorWithNumbers;

/** An account that holds a number for each way, and the links such a provider makes. */
final class AWayIsPaidThroughItsNumberTest extends PaymentEngineTestCase
{
    private FakeConnectorWithNumbers $connector;

    private PaymentGatewayAccount $account;

    private int $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectors($this->fake = $this->connector = new FakeConnectorWithNumbers(['methods' => PaymentMethodKind::cases()]));
        $this->connector->numbers = ['AED' => [
            new ChosenWay(kind: PaymentMethodKind::MOBILE_WALLET, integration: '11'),
            new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'valu', integration: '12'),
            new ChosenWay(kind: PaymentMethodKind::BANK_INSTALMENTS, integration: '13'),
        ]];
        $this->account = $this->aShopThatCollects()->refresh();
        PaymentAccountAssignment::query()->where('account_id', $this->account->id)
            ->update(['methods' => json_encode(['mobile_wallet', 'pay_later', 'bank_instalments', 'hosted_page', 'pay_code'])]);
        $this->order = $this->anOrderOf('AE', (int) $this->account->legal_entity_id);
    }

    #[DataProvider('waysWithANumber')]
    public function test_the_number_of_the_account_is_filled_in_and_frozen(string $kind, ?string $programme, ?string $number): void
    {
        $this->carries($kind, (string) $programme);

        $attempt = $this->begun(['kind' => $kind, 'programme' => $programme, 'integration' => '99']);
        $this->connector->numbers = [];

        self::assertSame([$kind, $programme, $number], [$attempt->refresh()->way, $attempt->programme, $attempt->integration]);
    }

    /** @return array<string, array{string, ?string, ?string}> */
    public static function waysWithANumber(): array
    {
        return [
            'a way' => ['mobile_wallet', null, '11'],
            'a lender' => ['pay_later', 'valu', '12'],
            'a bank behind the number of all banks' => ['bank_instalments', 'invented_bank', '13'],
            'the page, which has none of its own' => ['hosted_page', null, null],
        ];
    }

    public function test_an_account_that_lost_its_number_starts_nothing(): void
    {
        $this->carries('mobile_wallet');
        $this->connector->numbers = [];

        $this->expectException(PaymentWayNotOfferedException::class);
        try {
            $this->begun(['kind' => 'mobile_wallet']);
        } finally {
            self::assertSame([0, []], [PaymentAttempt::query()->count(), $this->connector->provider->calls]);
        }
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('rowsOfAVersion')]
    public function test_a_way_without_a_number_cannot_be_published(array $row, bool $isRefused, string $currency = 'AED'): void
    {
        $this->connector->numbers = [$currency => $this->connector->numbers['AED']];
        $document = app(SettingsDocument::class)->inForce();
        $document['ways'] = [[...$this->row('', ''), 'plan' => '', ...$row]];

        $refused = [];
        try {
            app(SettingsVersions::class)->draft(by: 1, document: $document);
        } catch (PaymentSettingsRefusedException $exception) {
            $refused = array_map(static fn (SettingsProblem $one): array => [$one->words, $one->rows], $exception->problems);
        }

        self::assertSame($isRefused ? [[FakeConnectorWithNumbers::NO_NUMBER, ['ways.0']]] : [], $refused);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: bool, 2?: string}> */
    public static function rowsOfAVersion(): array
    {
        return [
            'it has one' => [['kind' => 'mobile_wallet'], false],
            'it has one in another currency' => [['kind' => 'mobile_wallet'], true, 'USD'],
            'it has none' => [['kind' => 'pay_code'], true],
            'it has none and is switched off' => [['kind' => 'pay_code', 'pays' => false], false],
            'the number of another way was written' => [['kind' => 'mobile_wallet', 'integration' => '12'], true],
            'its own number was written' => [['kind' => 'mobile_wallet', 'integration' => '11'], false],
            'a lender it knows' => [['kind' => 'pay_later', 'programme' => 'valu'], false],
            'a lender it does not' => [['kind' => 'pay_later', 'programme' => 'forsa'], true],
            'all lenders, which are chosen by name' => [['kind' => 'pay_later'], false],
            'one wallet, where all have one number' => [['kind' => 'mobile_wallet', 'programme' => 'one_wallet'], true],
            'the page' => [['kind' => 'hosted_page'], false],
        ];
    }

    public function test_a_link_is_made_once_and_shown_again_and_ended_before_another_way_opens(): void
    {
        $this->carries('mobile_wallet');
        $this->carries('pay_later', 'valu');
        $first = $this->begun(['kind' => 'mobile_wallet']);
        $endsAt = now()->addDays(3)->startOfSecond();

        $this->provider()->startAsALink(attemptId: $first->id, endsAt: $endsAt, notifyAt: '');
        $this->provider()->startAsALink(attemptId: $first->id, endsAt: $endsAt, notifyAt: '');
        $this->provider()->start(attemptId: $first->id, returnTo: '', notifyAt: '');

        $shown = $first->refresh()->toAttempt()->shown;
        self::assertSame([ShownToPay::LINK, 1], [$shown->as, $this->connector->provider->timesCalled('link')]);
        $until = $first->held_until === null ? $endsAt : $endsAt->min($first->held_until);
        self::assertSame($until->format(DATE_ATOM), $shown->endsAt, 'No longer than what is paid for is held.');

        $second = $this->begun(['kind' => 'pay_later', 'programme' => 'valu']);
        self::assertSame([PaymentState::CANCELLED, PaymentState::CREATED], [$first->refresh()->state, $second->state]);
        self::assertSame(1, $this->connector->provider->timesCalled('end'));
    }

    public function test_a_gateway_that_makes_no_links_is_sent_nothing(): void
    {
        $this->carries('mobile_wallet');
        $attempt = $this->begun(['kind' => 'mobile_wallet']);
        $this->connectors($fake = new FakeConnector(['methods' => PaymentMethodKind::cases()]));
        self::assertFalse($this->provider()->makesLinks(gateway: FakeConnector::KEY));

        try {
            $this->provider()->startAsALink(attemptId: $attempt->id, endsAt: now()->addDay(), notifyAt: '');
            self::fail('It was sent.');
        } catch (PaymentWayNotOfferedException) {
            self::assertSame([PaymentState::CREATED, []], [$attempt->refresh()->state, $fake->provider->calls]);
        }
    }

    public function test_a_field_of_one_region_is_asked_of_its_accounts_alone(): void
    {
        $this->connectors(new FakeConnector(['regions' => ['north' => 'north.test', 'south' => 'south.test'], 'fields' => [
            new CredentialField(name: FakeConnector::SECRET, words: 'api_key'),
            new CredentialField(name: 'number_of_the_north', words: 'api_key', regions: ['north']),
        ]]));
        $missing = fn (string $region): array => app(MerchantAccounts::class)->missing(account: $this->account->setAttribute('region', $region));

        self::assertSame([['number_of_the_north'], []], [$missing('north'), $missing('south')]);
    }

    public function test_an_account_nobody_divided_is_asked_about_all_it_ticks_but_lenders_without_a_name(): void
    {
        $problems = app(ChecksSettings::class)->problems(document: app(SettingsDocument::class)->inForce());

        self::assertSame([['bank_instalments', 'hosted_page', 'mobile_wallet', 'pay_code'], []], $this->connector->asked);
        self::assertSame([[FakeConnectorWithNumbers::NO_NUMBER, ['assignments.0']]], array_map(static fn (SettingsProblem $one): array => [$one->words, $one->rows], $problems));
    }

    public function test_what_is_closed_is_told_by_name_and_what_lies_below_it_is_not_open(): void
    {
        $document = app(SettingsDocument::class)->inForce();
        $document['ways'] = array_map(fn (array $row): array => [...$this->row($row[0], $row[1]), 'plan' => '', 'pays' => $row[2]], [
            ['hosted_page', '', true], ['mobile_wallet', '', true], ['pay_later', '', false], ['pay_later', 'valu', true], ['pay_code', 'one_network', false],
        ]);

        self::assertSame([], app(ChecksSettings::class)->problems(document: app(SettingsDocument::class)->written(document: $document)));
        self::assertSame([['hosted_page', 'mobile_wallet'], ['pay_code:one_network', 'pay_later']], $this->connector->asked);
    }

    private function provider(): AsksTheProvider
    {
        return app(AsksTheProvider::class);
    }

    private function carries(string $kind, string $programme = ''): void
    {
        PaymentAccountWay::query()->create($this->row($kind, $programme));
    }

    /** @return array<string, mixed> */
    private function row(string $kind, string $programme): array
    {
        return [
            'account_id' => $this->account->id, 'market' => 'AE', 'company_id' => $this->account->legal_entity_id, 'currency' => 'AED',
            'kind' => $kind, 'programme' => $programme, 'pays' => true, 'shows' => true,
        ];
    }

    private function begun(array $way): PaymentAttempt
    {
        $payment = $this->aPaymentFor(currency: 'AED', amount: 100, order: $this->order);
        $payment->additional_data = json_encode([...json_decode($payment->additional_data, true), StartsAPayment::WAY => $way]);
        $address = $this->inStorefront('AE', static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));

        return PaymentAttempt::query()->findOrFail(basename($address));
    }
}
