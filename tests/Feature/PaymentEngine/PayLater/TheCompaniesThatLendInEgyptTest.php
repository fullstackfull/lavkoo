<?php

namespace Tests\Feature\PaymentEngine\PayLater;

use App\Enums\Bnpl\LendingProgramme;
use App\Enums\Bnpl\PlansAreSeen;
use App\Enums\Bnpl\ProgrammeStanding;
use App\Enums\Bnpl\SaidByAProvider;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Bnpl\Plans\PlansOfAWay;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProgrammeAt;
use App\Services\Payments\Bnpl\Plans\ProgrammeRegister;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use App\Services\Payments\Local\Paymob\PaymobWay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TheCompaniesThatLendInEgyptTest extends TestCase
{
    /** The table of the owner, and the gateways it wants looked at. */
    private const WANTED = [
        'valu' => ['paymob_accept', 'fawrypay', 'kashier'],
        'souhoola' => ['paymob_accept', 'fawrypay', 'kashier'],
        'forsa' => ['paymob_accept', 'fawrypay', 'kashier'],
        'aman' => ['paymob_accept', 'kashier'],
        'contact' => ['paymob_accept', 'kashier'],
        'mogo' => ['paymob_accept', 'kashier'],
        'tru' => ['paymob_accept', 'kashier'],
        'sympl' => ['paymob_accept'],
        'seven' => ['paymob_accept'],
        'klivvr' => ['paymob_accept'],
        'halan' => ['paymob_accept'],
        'premium' => ['paymob_accept'],
        'mylo' => ['paymob_accept'],
        'octo' => ['kashier'],
        'myfawry_taqseet' => ['fawrypay'],
        'erada' => ['kashier'],
    ];

    private ProgrammeRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->register = app(ProgrammeRegister::class);
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function rowsOfTheOwner(): iterable
    {
        foreach (self::WANTED as $programme => $gateways) {
            yield $programme => [$programme, $gateways];
        }
    }

    /** @param list<string> $gateways */
    #[Test]
    #[DataProvider('rowsOfTheOwner')]
    public function each_company_stands_at_its_gateways_and_is_closed_at_every_other(string $programme, array $gateways): void
    {
        $carriers = array_map(static fn (ProgrammeAt $row): string => $row->gateway, $this->register->carriersOf(LendingProgramme::from($programme)));
        $this->assertSame($gateways, $carriers);

        foreach (['paymob_accept', 'fawrypay', 'kashier'] as $gateway) {
            $shown = app(PlansOfAWay::class)->under($this->price($gateway), new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: $programme));
            $row = $this->register->at($programme, $gateway);
            $this->assertSame(in_array($gateway, $gateways, true), $row !== null);
            $this->assertSame($row?->plans === PlansAreSeen::WHEN_PAYING, $shown !== null, "{$programme} at {$gateway}");
            $this->assertTrue($shown?->isSeenOnlyWhenPaying() ?? true, 'No paper gives a figure before paying, so none is shown.');
        }
    }

    #[Test]
    public function the_register_holds_what_was_asked_for_once_and_every_row_has_its_paper_and_its_day(): void
    {
        $this->assertSame(array_column(LendingProgramme::cases(), 'value'), array_keys(self::WANTED));
        $seen = [];
        foreach ($this->register->all() as $row) {
            $seen[] = "{$row->programme->value} {$row->gateway}";
            $this->assertMatchesRegularExpression('~^https://([a-z]+\.)+(paymob\.com|fawrystaging\.com|kashier\.io)/~', $row->source);
            $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d$/', $row->readOn);
            $this->assertSame(['EG', 'EGP'], [$row->country, $row->currency]);
        }
        $this->assertSame(array_unique($seen), $seen);
    }

    #[Test]
    public function what_paymob_gives_back_is_what_its_connector_does(): void
    {
        $lenders = array_filter(PaymobWay::cases(), static fn (PaymobWay $way): bool => $way->kind() === PaymentMethodKind::PAY_LATER);
        foreach ($lenders as $way) {
            $row = $this->register->at((string) $way->programme(), PaymobConnector::KEY);
            $this->assertSame([$way->givesBackAPart(), $way->value], [$row->givesBackAPart === SaidByAProvider::YES, $row->accountField]);
        }
        $this->assertSame(SaidByAProvider::NO, $this->register->at('seven', PaymobConnector::KEY)->givesBackAPart);
        $this->assertSame(SaidByAProvider::NOT_SAID, $this->register->at('valu', 'kashier')->givesBackAPart, 'what Paymob says is not copied to another');
    }

    #[Test]
    public function a_name_of_one_place_or_gateway_is_never_given_for_another(): void
    {
        $souhoola = fn (string $gateway, string $place): ?string => $this->register->at('souhoola', $gateway)->nameAt($place);

        $this->assertSame('SOUHOOLA', $souhoola('fawrypay', ProgrammeAt::ON_ITS_PAGE));
        $this->assertSame('souhoola', $souhoola('kashier', ProgrammeAt::BY_THE_SERVER));
        $this->assertNull($souhoola('kashier', ProgrammeAt::ON_ITS_PAGE), 'Its contract gives this one.');
        $this->assertNull($souhoola('paymob_accept', ProgrammeAt::BY_THE_SERVER), 'Paymob is told a number.');
        $this->assertSame('Premium6', $this->register->at('premium', 'paymob_accept')->nameAt(ProgrammeAt::IN_THE_APP));
    }

    #[Test]
    public function erada_waits_for_a_document_and_shows_nothing(): void
    {
        $erada = $this->register->at('erada', 'kashier');

        $this->assertSame([ProgrammeStanding::NEEDS_A_DOCUMENT, PlansAreSeen::NOT_SAID, []], [$erada->standing, $erada->plans, $erada->names]);
    }

    #[Test]
    public function every_company_has_its_name_in_every_language(): void
    {
        foreach (glob(resource_path('lang/*/new-messages.php')) as $file) {
            $words = require $file;
            foreach (LendingProgramme::cases() as $programme) {
                $this->assertNotEmpty($words[$programme->words()] ?? null, "{$programme->value} in {$file}");
            }
            $this->assertArrayHasKey('tabby_checks_that_its_line_stands_under_every_price', $words);
        }
    }

    #[Test]
    public function the_page_says_what_the_code_says(): void
    {
        $check = new Process([PHP_BINARY, base_path('scripts/payments/programme_table.php'), '--check']);

        $this->assertSame(0, $check->run(), $check->getOutput() . $check->getErrorOutput());
    }

    private function price(string $gateway, string $currency = 'EGP'): PriceShown
    {
        return new PriceShown(
            account: new AccountInUse(id: 7, gateway: $gateway, environment: 'test', region: null, externalMerchant: null, credentials: []),
            market: 'EG',
            orderCountry: 'EG',
            currency: $currency,
            amount: '2400',
            language: 'ar',
        );
    }
}
