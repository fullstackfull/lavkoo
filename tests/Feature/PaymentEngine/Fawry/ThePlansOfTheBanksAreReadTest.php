<?php

namespace Tests\Feature\PaymentEngine\Fawry;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Fawry\FawryBankPlan;
use App\Services\Payments\Fawry\FawryBankPlans;
use App\Services\Payments\Fawry\FawryConnector;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\PaysLocally;
use Tests\Support\Payments\SimulatedFawry;

/** The plan is the sample of Fawry's own page "Bank Installments", read on 2027-01-01. */
final class ThePlansOfTheBanksAreReadTest extends PaymentEngineTestCase
{
    use PaysLocally;

    private SimulatedFawry $fawry;

    private AccountInUse $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2020-01-01', 'UTC'));
        $this->fawry = SimulatedFawry::open();
        $this->account = $this->accountOf(FawryConnector::KEY, ['merchant_code' => 'M+ONE/1==', 'secure_key' => 'made-up-key']);
    }

    public function test_a_plan_is_told_with_its_bank_and_months_whether_one_or_a_list_is_answered(): void
    {
        $expected = new FawryBankPlan(id: '1', bank: 'VC', bankInArabic: 'VC', bankInEnglish: 'VC', cards: 'VC', months: 5, rate: '5');

        $this->fawry->plans = self::plan();
        $this->assertEquals([$expected], $this->plansFor('580.55'));
        $this->fawry->plans = [self::plan(), self::plan(['id' => 2])];
        $this->assertSame(['1', '2'], array_column($this->plansFor('580.55'), 'id'));

        $this->assertSame(['accountNumber' => 'M+ONE/1=='], $this->fawry->asked[0]['body'], 'Nothing of a customer or a card is asked with.');
    }

    public function test_the_limits_belong_to_the_plan(): void
    {
        $this->fawry->plans = [self::plan()];

        $this->assertSame([0, 1, 1, 0], array_map(fn (string $amount): int => count($this->plansFor($amount)), ['9.99', '10', '1000', '1000.01']));
    }

    /** @return array<string, array{0: array<string, mixed>, 1?: array<string, mixed>}> */
    public static function closed(): array
    {
        return [
            'not active' => [['status' => ['code' => 'STOPPED']]],
            'not online' => [['online' => false]],
            'ended' => [['endDate' => 1555891200001]],
            'not begun' => [['startDate' => 1598831999999]],
            'without limits' => [['maxAmount' => null]],
            'without a bank' => [['accountType' => ['code' => 'VC']]],
            'without months' => [['noOfMonths' => 0]],
            'for certain goods' => [[], ['applyTo' => 'SPECIFIC_PRODUCTS']],
            'for one product' => [[], ['productsCodes' => ['C-1']]],
        ];
    }

    #[DataProvider('closed')]
    public function test_a_plan_that_may_not_hold_is_not_told(array $plan, array $beside = []): void
    {
        $this->fawry->plans = [[...self::plan($plan), ...$beside]];

        $this->assertSame([], $this->plansFor('580.55'));
    }

    public function test_an_answer_nobody_can_read_is_not_a_list_without_plans(): void
    {
        $this->assertNull($this->plansFor('580.55'));

        $this->fawry->plans = [self::plan()];
        $this->fawry->loseTheNextAnswer();
        $this->assertNull($this->plansFor('580.55'));
        $this->assertNull(app(FawryBankPlans::class)->of(account: $this->account, amount: ExactAmount::of(amount: '10', currency: 'SAR', places: 2)));
    }

    /** @return list<FawryBankPlan>|null */
    private function plansFor(string $amount): ?array
    {
        return app(FawryBankPlans::class)->of(account: $this->account, amount: ExactAmount::of(amount: $amount, currency: 'EGP', places: 2));
    }

    /** @param array<string, mixed> $as @return array<string, mixed> */
    private static function plan(array $as = []): array
    {
        $bank = ['id' => 1, 'nameEn' => 'VC', 'nameAr' => 'VC', 'code' => 'VC', 'swfCode' => 'VC'];

        return [
            'id' => 1,
            'installmentPlan' => [...[
                'id' => 1, 'nameAr' => '5 months', 'nameEn' => '5 months', 'rate' => 5.0, 'noOfMonths' => 5, 'merchantProfileCode' => 'TEST525785',
                'minAmount' => 10.0, 'maxAmount' => 1000.0, 'startDate' => 1555891200000, 'endDate' => 1598832000000, 'online' => true,
                'status' => ['id' => 1, 'code' => 'ACTIVE', 'nameAr' => 'ACTIVE', 'nameEn' => 'ACTIVE'],
                'accountType' => ['id' => 1, 'nameEn' => 'VC', 'nameAr' => 'VC', 'code' => 'VC', 'bank' => $bank, 'pans' => ['500555']],
                'type' => 'INDIRECT',
            ], ...$as],
            'applyTo' => 'ANY_PRODUCT', 'products' => [], 'productsCodes' => [], 'variants' => [], 'categories' => [], 'requiredItemsValidation' => false,
        ];
    }
}
