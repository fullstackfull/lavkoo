<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Exceptions\PaymentSettingsRefusedException;
use App\Exceptions\StalePaymentSettingsException;
use App\Models\LegalEntity;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Engine\Settings\SettingsDifference;
use App\Services\Payments\Engine\Settings\SettingsInForce;
use App\Services\Payments\Engine\Settings\SettingsProblem;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use DomainException;
use Tests\Support\Payments\FakeConnector;

/** docs/payments/PROGRAM.md, rules 4 and 10. */
final class SettingsArePublishedInVersionsTest extends PaymentEngineTestCase
{
    private LegalEntity $company;

    private PaymentGatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->aCompanyIn('AE');
        $this->account = $this->aMerchant(company: $this->company, merchant: 'M-ONE');
    }

    public function test_a_draft_changes_nothing_and_a_published_version_counts_from_the_next_question(): void
    {
        $draft = $this->versions()->draft(by: 1, document: $this->document([$this->line()]));
        self::assertSame([], $this->offered($this->decide($this->aContext('AE', $this->company, 'AED'))));
        self::assertSame([SettingsDifference::ADDED, SettingsDifference::ADDED], array_column($this->versions()->difference($draft), 'kind'));

        $this->versions()->publish(draft: $draft, by: 2, note: 'The first');

        $decision = $this->decide($this->aContext('AE', $this->company, 'AED'));
        self::assertSame([FakeConnector::KEY], $this->offered($decision));
        self::assertSame(1, $decision->version);
        self::assertSame([], $this->versions()->difference($draft->refresh()));
    }

    public function test_a_version_drawn_up_from_an_older_one_is_refused_with_what_changed(): void
    {
        $mine = $this->versions()->draft(by: 1, document: $this->document([$this->line(['priority' => 5])]));
        $this->versions()->publish($this->versions()->draft(by: 2, document: $this->document([$this->line(['max_amount' => '50'])])), by: 2);

        try {
            $this->versions()->publish(draft: $mine, by: 1);
            self::fail('A stale version was published.');
        } catch (StalePaymentSettingsException $stale) {
            self::assertSame(1, $stale->number);
            self::assertSame('50', $stale->since[0]['row']['max_amount']);
        }
        self::assertSame(PaymentSettingsVersion::DRAFT, $mine->refresh()->state);
        self::assertSame(100, PaymentAccountAssignment::query()->sole()->priority);
    }

    public function test_a_save_on_an_older_save_of_a_draft_is_refused(): void
    {
        $draft = $this->versions()->draft(by: 1);
        $this->versions()->save(draft: $draft, document: $this->document([$this->line(['priority' => 5])]), revision: 1, by: 1);

        $this->expectException(StalePaymentSettingsException::class);
        $this->versions()->save(draft: $draft, document: $this->document([$this->line(['priority' => 9])]), revision: 1, by: 2);
    }

    public function test_an_earlier_version_comes_back_as_a_new_one_and_every_line_keeps_its_number(): void
    {
        $first = $this->versions()->publish($this->versions()->draft(by: 1, document: $this->document([$this->line()])), by: 1);
        $number = PaymentAccountAssignment::query()->sole()->id;
        $this->versions()->publish($this->versions()->draft(by: 1, document: ['assignments' => [], 'offers' => []]), by: 1);
        self::assertFalse(PaymentAccountAssignment::query()->sole()->is_on);
        self::assertSame(0, PaymentGatewayOffer::query()->count());

        $back = $this->versions()->backTo(version: $first->refresh(), by: 1);

        self::assertSame([3, 1], [$back->number, $back->back_to]);
        self::assertSame([$number, true], [PaymentAccountAssignment::query()->sole()->id, PaymentAccountAssignment::query()->sole()->is_on]);
        self::assertSame([3, 2, 1], $this->versions()->history()->pluck('number')->all());
        self::assertSame(3, app(SettingsInForce::class)->number());
    }

    public function test_what_was_published_or_thrown_away_is_not_written_again(): void
    {
        $draft = $this->versions()->draft(by: 1);
        $this->versions()->discard($draft);

        $this->expectException(DomainException::class);
        $this->versions()->publish($draft, by: 1);
    }

    public function test_two_assignments_that_come_out_alike_are_not_saved(): void
    {
        $other = $this->aMerchant(company: $this->company, merchant: 'M-TWO');
        $live = $this->aMerchant(company: $this->company, merchant: 'M-LIVE', environment: 'live');

        self::assertSame(
            ['two_accounts_would_take_the_same_payment', ['assignments.0', 'assignments.1']],
            $this->firstProblem([$this->line(), $this->line(['account_id' => $other->id])]),
        );
        self::assertSame('two_accounts_would_take_the_same_payment', $this->firstProblem([
            $this->line(['max_amount' => '100']), $this->line(['account_id' => $other->id, 'min_amount' => '100', 'max_amount' => '200']),
        ])[0], 'A payment of exactly a hundred would have two.');

        foreach ([
            'another priority' => ['account_id' => $other->id, 'priority' => 200],
            'fewer channels' => ['account_id' => $other->id, 'channels' => ['ios']],
            'another currency' => ['account_id' => $other->id, 'currency' => 'KWD'],
            'another mode' => ['account_id' => $live->id],
            'switched off' => ['account_id' => $other->id, 'is_on' => false],
            'after the other ended' => ['account_id' => $other->id, 'starts_at' => '2099-01-01 00:00:00'],
        ] as $why => $instead) {
            $first = $this->line($why === 'after the other ended' ? ['ends_at' => '2099-01-01 00:00:00'] : []);
            self::assertNull($this->firstProblem([$first, $this->line($instead)]), $why);
        }
    }

    public function test_an_account_used_outside_is_assigned_only_where_the_owner_of_every_payment_can_be_proved(): void
    {
        $shared = $this->aMerchant(company: $this->company, merchant: 'M-SHARED', facts: ['is_shared_outside' => true]);

        $this->connectors(new FakeConnector(['tellsOurReference' => false]));
        self::assertSame('a_shared_account_needs_a_gateway_that_tells_whose_payment_it_is', $this->firstProblem([$this->line(['account_id' => $shared->id])])[0]);

        $this->connectors(new FakeConnector());
        self::assertNull($this->firstProblem([$this->line(['account_id' => $shared->id])]));
    }

    public function test_what_could_never_be_chosen_is_refused_with_its_place(): void
    {
        foreach ([
            'choose_an_account_that_can_serve_several_shops' => ['account_id' => 999],
            'this_account_is_of_another_gateway' => ['gateway' => 'another'],
            'choose_the_shop_and_the_currency' => ['currency' => ''],
            'the_amounts_from_and_to_are_not_right' => ['min_amount' => '10', 'max_amount' => '9.999'],
            'it_ends_before_it_starts' => ['starts_at' => '2027-02-01', 'ends_at' => '2027-01-01'],
            'choose_where_it_is_offered' => ['channels' => []],
            'choose_a_way_to_pay_this_gateway_has' => ['methods' => ['cash']],
        ] as $words => $instead) {
            self::assertSame([$words, ['assignments.0']], $this->firstProblem([$this->line($instead)]), $words);
        }
        self::assertSame('the_amounts_from_and_to_are_not_right', $this->firstProblem([$this->line(['min_amount' => '1.0005'])])[0]);
        self::assertSame('the_amounts_from_and_to_are_not_right', $this->firstProblem([$this->line(['min_amount' => 'ten'])])[0]);
        self::assertSame('the_same_line_is_written_twice', $this->firstProblem([$this->line(), $this->line()])[0]);
    }

    public function test_no_version_holds_a_secret(): void
    {
        $version = $this->versions()->publish($this->versions()->draft(by: 1, document: $this->document([$this->line()])), by: 1);

        self::assertStringNotContainsString('a-made-up-key', $version->toJson());
        self::assertStringNotContainsString('credentials', $version->toJson());
    }

    /** @param array<string, mixed> $instead @return array<string, mixed> */
    private function line(array $instead = []): array
    {
        return [
            'account_id' => $this->account->id, 'gateway' => FakeConnector::KEY, 'market' => 'AE', 'company_id' => $this->company->id, 'currency' => 'AED',
            'channels' => ['web', 'ios', 'android'], 'methods' => ['card'], 'is_on' => true, ...$instead,
        ];
    }

    /** @param list<array<string, mixed>> $lines @return array<string, mixed> */
    private function document(array $lines): array
    {
        return ['assignments' => $lines, 'offers' => [['gateway' => FakeConnector::KEY, 'market' => 'AE', 'is_on' => true, 'environment' => 'test']]];
    }

    /** @param list<array<string, mixed>> $lines @return array{string, list<string>}|null */
    private function firstProblem(array $lines): ?array
    {
        try {
            $this->versions()->draft(by: 1, document: $this->document($lines));

            return null;
        } catch (PaymentSettingsRefusedException $refused) {
            return array_map(static fn (SettingsProblem $problem): array => [$problem->words, $problem->rows], $refused->problems)[0];
        }
    }

    private function versions(): SettingsVersions
    {
        return app(SettingsVersions::class);
    }
}
