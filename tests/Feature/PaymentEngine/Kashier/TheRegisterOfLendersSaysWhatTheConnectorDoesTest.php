<?php

namespace Tests\Feature\PaymentEngine\Kashier;

use App\Enums\Bnpl\LendingProgramme;
use App\Enums\Bnpl\ProgrammeStanding;
use App\Enums\Bnpl\SaidByAProvider;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Bnpl\Plans\ProgrammeAt;
use App\Services\Payments\Bnpl\Plans\ProgrammesOfEgypt;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Kashier\KashierAccount;
use App\Services\Payments\Kashier\KashierConnector;
use App\Services\Payments\Kashier\KashierWay;
use Tests\TestCase;

/** What the register of lenders says of Kashier is what its connector sends, so that no lender is promised on a page it cannot be held to. */
final class TheRegisterOfLendersSaysWhatTheConnectorDoesTest extends TestCase
{
    public function test_a_lender_has_the_same_name_for_the_page_in_both_and_waits_for_the_same_field(): void
    {
        $rows = array_filter(iterator_to_array(app(ProgrammesOfEgypt::class)->all(), false), static fn (ProgrammeAt $row): bool => $row->gateway === KashierConnector::KEY);
        $this->assertCount(9, $rows);

        foreach ($rows as $row) {
            $lender = $row->programme;
            $name = $row->names[ProgrammeAt::ON_ITS_PAGE] ?? null;
            $this->assertSame($name === null ? 'lender_name_is_not_known' : "bnpl[{$name}]", $this->onThePage($lender), $lender->value);
            $this->assertSame($name !== null, $row->standing === ProgrammeStanding::DOCUMENTED, $lender->value);
            $this->assertSame($row->standing === ProgrammeStanding::NEEDS_THE_CONTRACT ? KashierAccount::LENDER_NAMES : null, $row->accountField, $lender->value);
            if ($row->accountField !== null) {
                $this->assertSame('bnpl[as-the-contract-says]', $this->onThePage($lender, "{$lender->value}=as-the-contract-says"));
            }
        }
    }

    public function test_neither_says_that_a_loan_is_given_back(): void
    {
        $description = app(KashierConnector::class)->describe();
        foreach (app(ProgrammesOfEgypt::class)->all() as $row) {
            if ($row->gateway === KashierConnector::KEY) {
                $this->assertSame([SaidByAProvider::NOT_SAID, SaidByAProvider::NOT_SAID], [$row->givesBack, $row->givesBackAPart]);
                $this->assertTrue($description->isAmong(way: $this->way($row->programme), ways: $description->givesNothingBack));
            }
        }
    }

    private function onThePage(LendingProgramme $lender, string $names = ''): string
    {
        $account = new AccountInUse(id: 1, gateway: KashierConnector::KEY, environment: 'test', region: null, externalMerchant: null, credentials: [KashierAccount::LENDER_NAMES => $names]);
        $way = KashierWay::of(way: $this->way($lender), account: $account, currency: 'EGP', namesAWallet: false);

        return is_string($way) ? $way : (string) $way->onThePage;
    }

    private function way(LendingProgramme $lender): ChosenWay
    {
        return new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: $lender->value);
    }
}
