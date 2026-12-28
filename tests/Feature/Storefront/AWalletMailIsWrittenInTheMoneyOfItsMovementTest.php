<?php

namespace Tests\Feature\Storefront;

use App\Events\AddFundToWalletEvent;
use App\Mail\AddFundToWallet;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Storefront\LedgerAttribution;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsLedgerTables;

/**
 * The e-mail that tells a customer money came into the wallet names the money that came in.
 *
 * It is raised by the gateway's callback, which is served in no storefront, so 25.125 dinars paid in Kuwait were announced as `25.13SAR`. The movement the e-mail
 * is about says what the gateway took, exactly as an order does, and is asked the same way. One that says nothing is announced as it always was, and so is the
 * balance after it, which is one number over every market. A market that trades in its own currency keeps its wallet closed today and starts no top-up
 * ({@see \App\Services\Storefront\StorefrontCurrency::OVERRIDDEN_SETTINGS}), so the dinars are what the first of them will say.
 */
class AWalletMailIsWrittenInTheMoneyOfItsMovementTest extends OrderNotificationTestCase
{
    use BuildsLedgerTables;

    private const PAYMENT = '5b1c1c9a-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createWalletAndLoyaltyLedgers();
        $this->ledgerMigration()->up();
        $this->createTheTopUpBonusTable();
        app(LedgerAttribution::class)->flush();
        DB::table('business_settings')->updateOrInsert(['type' => 'wallet_status'], ['value' => '1']);

        $this->captureTheEmailsTheMailerRenders();
        $this->seedEmailTemplate(
            templateName: 'add-fund-to-wallet',
            userType: 'customer',
            titleInEnglish: 'Money in your wallet',
            titleInArabic: 'رصيد في محفظتك',
            design: 'add-fund-to-wallet',
        );
    }

    /**
     * @param string|null $country where the top-up was started, or null before there were markets
     * @param list<string> $announced the credit, the balance and the debit
     */
    #[DataProvider('topUps')]
    public function test_a_top_up_is_announced_as_what_was_paid(bool $converts, ?string $country, string $currency, float $paid, array $announced): void
    {
        $this->thePlatformKeepsAmounts(inABaseCurrency: $converts);

        if ($country !== null) {
            $this->switchStorefrontsOn(withTheirOwnCurrency: !$converts);
        }

        $this->topUp(customer: $this->makeCustomer(['app_language' => 'en']), country: $country, currency: $currency, paid: $paid);

        $this->assertSame($country === null ? null : $currency, DB::table('wallet_transactions')->value('currency_code'), 'what the movement says of itself');
        $this->assertSame($announced, $this->amountsOf(mail: $this->bodyOfTheEmailTheMailerSent()));
    }

    /** @return array<string, array{converts: bool, country: ?string, currency: string, paid: float, announced: list<string>}> */
    public static function topUps(): array
    {
        $riyals = ['currency' => 'SAR', 'paid' => 100.5, 'announced' => ['100.50SAR', '100.50SAR', '0.00SAR']];
        $dinars = ['currency' => 'KWD', 'paid' => 25.125, 'announced' => ['25.125KWD', '25.13SAR', '0.000KWD']];

        return [
            'before there were markets' => ['converts' => false, 'country' => null] + $riyals,
            'riyals paid in Saudi Arabia' => ['converts' => false, 'country' => 'SA'] + $riyals,
            'dinars paid in Kuwait' => ['converts' => false, 'country' => 'KW'] + $dinars,
            // 100.5 riyals are kept as 26.8 of the base currency: the riyal the movement names is what the gateway took, not what is kept.
            'riyals paid on a platform that converts' => ['converts' => true, 'country' => 'SA'] + $riyals,
        ];
    }

    /** The balance a customer has over every market is not in the currency of the last top-up: 100 riyals and 25.125 dinars are not 125.125 dinars. */
    public function test_the_balance_over_every_market_is_not_announced_as_dinars(): void
    {
        $this->thePlatformKeepsAmounts(inABaseCurrency: false);
        $this->switchStorefrontsOn(withTheirOwnCurrency: true);

        $this->topUp(customer: $this->makeCustomer(['app_language' => 'en', 'wallet_balance' => 100]), country: 'KW', currency: 'KWD', paid: 25.125);

        $this->assertSame(['25.125KWD', '125.13SAR', '0.000KWD'], $this->amountsOf(mail: $this->bodyOfTheEmailTheMailerSent()));
    }

    /** The letter of points made into money says the same three amounts as the letter of a top-up, and says the balance first where a mailbox shows its first words. */
    public function test_the_letter_of_points_made_into_money_says_them_the_same(): void
    {
        $this->thePlatformKeepsAmounts(inABaseCurrency: false);
        $this->switchStorefrontsOn(withTheirOwnCurrency: true);
        $this->topUp(customer: $this->makeCustomer(['app_language' => 'en', 'wallet_balance' => 100]), country: 'KW', currency: 'KWD', paid: 25.125);

        $this->assertSame(['125.13SAR', '25.125KWD', '125.13SAR', '0.000KWD'], $this->amountsOf(mail: (new AddFundToWallet(WalletTransaction::with('user')->firstOrFail()))->render()));
    }

    /** An operator's credit belongs to no market, whatever the markets are switched to, and is announced in the money of the platform. */
    public function test_a_credit_made_by_hand_is_announced_as_it_always_was(): void
    {
        $this->thePlatformKeepsAmounts(inABaseCurrency: false);
        $this->switchStorefrontsOn();
        $customer = $this->makeCustomer(['app_language' => 'en']);
        $movement = CustomerWalletWriter::record(customerId: $customer->id, amount: 40, transactionType: 'add_fund_by_admin', reference: 'add_fund_by_admin');

        event(new AddFundToWalletEvent(email: $customer->email, data: [
            'walletTransaction' => $movement, 'userName' => $customer->f_name, 'userType' => 'customer', 'templateName' => 'add-fund-to-wallet',
            'subject' => 'Money in your wallet', 'title' => 'Money in your wallet',
        ]));

        $this->assertNull($movement->currency_code);
        $this->assertSame(['40.00SAR', '40.00SAR', '0.00SAR'], $this->amountsOf(mail: $this->bodyOfTheEmailTheMailerSent()));
    }

    /** Through the hook a gateway calls once the money is taken, in a request that belongs to no storefront. */
    private function topUp(User $customer, ?string $country, string $currency, float $paid): void
    {
        DB::table('payment_requests')->insert([
            'id' => self::PAYMENT, 'payer_id' => (string) $customer->id, 'payment_amount' => $paid, 'currency_code' => $currency,
            'payment_method' => 'my_fatoorah',
            'additional_data' => json_encode(['payment_mode' => 'web'] + ($country === null ? [] : ['storefront' => $country])), 'is_paid' => true,
        ]);

        add_fund_to_wallet_success(PaymentRequest::findOrFail(self::PAYMENT));
    }

    private function thePlatformKeepsAmounts(bool $inABaseCurrency): void
    {
        $model = $inABaseCurrency ? 'multi_currency' : 'single_currency';
        DB::table('business_settings')->updateOrInsert(['type' => 'currency_model'], ['value' => json_encode($model)]);
        Cache::flush();
    }

    /** @return list<string> every amount the e-mail prints, in the order it prints them */
    private function amountsOf(string $mail): array
    {
        preg_match_all('/[\d.,]+(?:SAR|KWD)\b/', strip_tags($mail), $amounts);

        return $amounts[0];
    }

    private function createTheTopUpBonusTable(): void
    {
        Schema::create('add_fund_bonus_categories', static function (Blueprint $table): void {
            $table->id();
            $table->string('bonus_type', 50);
            $table->decimal('bonus_amount', 40, 20)->default(0);
            $table->decimal('min_add_money_amount', 40, 20)->default(0);
            $table->decimal('max_bonus_amount', 40, 20)->nullable()->default(0);
            $table->dateTime('start_date_time')->nullable();
            $table->dateTime('end_date_time')->nullable();
            $table->boolean('is_active')->default(0);
            $table->timestamps();
        });
    }
}
