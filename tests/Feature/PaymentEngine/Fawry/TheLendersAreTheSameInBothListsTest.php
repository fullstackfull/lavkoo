<?php

namespace Tests\Feature\PaymentEngine\Fawry;

use App\Enums\Bnpl\SaidByAProvider;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Bnpl\Plans\ProgrammeAt;
use App\Services\Payments\Bnpl\Plans\ProgrammeRegister;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Fawry\FawryConnector;
use App\Services\Payments\Fawry\FawryWay;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;

/** What the register of lenders says of Fawry, held against what the connector does. */
final class TheLendersAreTheSameInBothListsTest extends PaymentEngineTestCase
{
    public function test_each_lender_is_opened_by_the_name_the_register_has_for_it(): void
    {
        $listed = [];
        foreach ($this->rows() as $row) {
            $way = FawryWay::of(way: new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: $row->programme->value));
            $this->assertSame($row->nameAt(ProgrammeAt::ON_ITS_PAGE), $way?->value);
            $listed[] = $way;
        }

        $this->assertEqualsCanonicalizing(
            array_column(array_filter(FawryWay::cases(), static fn (FawryWay $way): bool => $way->isALoan()), 'value'),
            array_column($listed, 'value'),
        );
    }

    public function test_neither_promises_that_money_of_a_lender_goes_back(): void
    {
        $this->assertContains(PaymentMethodKind::PAY_LATER->value, app(FawryConnector::class)->describe()->givesNothingBack);
        foreach ($this->rows() as $row) {
            $this->assertSame([SaidByAProvider::NOT_SAID, SaidByAProvider::NOT_SAID], [$row->givesBack, $row->givesBackAPart]);
        }
    }

    /** @return list<ProgrammeAt> */
    private function rows(): array
    {
        return array_values(array_filter(app(ProgrammeRegister::class)->all(), static fn (ProgrammeAt $row): bool => $row->gateway === FawryConnector::KEY));
    }
}
