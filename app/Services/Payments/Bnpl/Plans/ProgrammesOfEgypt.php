<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\LendingProgramme;
use App\Enums\Bnpl\PlansAreSeen;
use App\Enums\Bnpl\ProgrammeStanding;
use App\Enums\Bnpl\SaidByAProvider;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Local\Paymob\PaymobWay;

/** What the three gateways of Egypt say of each company that lends. Every line was read on the day it names and none was tried at a provider. */
final class ProgrammesOfEgypt
{
    private const READ_ON = '2027-01-01';

    private const PAYMOB = 'https://developers.paymob.com/paymob-docs/payments-and-features/payment-methods/bnpls-egy-ksa-uae';

    /** Those the page of Paymob gives "Mobile SDKs". */
    private const IN_THE_PACKAGE_OF_PAYMOB = [PaymobWay::VALU, PaymobWay::SOUHOOLA, PaymobWay::FORSA, PaymobWay::PREMIUM];

    private const FAWRY = 'https://developers.fawrystaging.com/fawrypay/serverSideApis/';

    private const KASHIER = 'https://developers.kashier.io/docs/';

    /** @return iterable<ProgrammeAt> */
    public function all(): iterable
    {
        yield from $this->atPaymob();
        yield from $this->atFawry();
        yield from $this->atKashier();
    }

    /** Paymob is told the number of an integration and no name. What can be given back is said once, by its connector. */
    private function atPaymob(): iterable
    {
        foreach (PaymobWay::cases() as $way) {
            if ($way->kind() !== PaymentMethodKind::PAY_LATER) {
                continue;
            }
            yield new ProgrammeAt(
                programme: LendingProgramme::from((string) $way->programme()),
                gateway: 'paymob_accept',
                standing: ProgrammeStanding::DOCUMENTED,
                source: self::PAYMOB,
                readOn: self::READ_ON,
                // The page of its lenders says "Premium" and the page of its app package "Premium6"; no paper says that they are one.
                names: $way === PaymobWay::PREMIUM ? [ProgrammeAt::IN_THE_APP => 'Premium6'] : [],
                accountField: $way->value,
                plans: PlansAreSeen::WHEN_PAYING,
                inItsAppPackage: in_array($way, self::IN_THE_PACKAGE_OF_PAYMOB, true) ? SaidByAProvider::YES : SaidByAProvider::NOT_SAID,
                givesBack: $way->givesBack() ? SaidByAProvider::YES : SaidByAProvider::NO,
                givesBackAPart: $way->givesBackAPart() ? SaidByAProvider::YES : SaidByAProvider::NO,
            );
        }
    }

    /** They are paid on the page of Fawry, which shows the plans after the customer has signed in there. No page says what becomes of a loan that is given back. */
    private function atFawry(): iterable
    {
        $pages = [
            'valuHostedPayment' => [LendingProgramme::VALU, 'VALU'],
            'souhoolaHostedPayment' => [LendingProgramme::SOUHOOLA, 'SOUHOOLA'],
            'forsaHostedPayment' => [LendingProgramme::FORSA, 'FORSA'],
            'myFawryTaqseetPayment' => [LendingProgramme::MYFAWRY_TAQSEET, 'MYFAWRYTAQSEET'],
        ];
        foreach ($pages as $page => [$programme, $name]) {
            yield new ProgrammeAt(
                programme: $programme,
                gateway: 'fawrypay',
                // Its page calls its own code and the number of a plan "placeholder values", to be confirmed with the contract.
                standing: $programme === LendingProgramme::MYFAWRY_TAQSEET ? ProgrammeStanding::NEEDS_THE_CONTRACT : ProgrammeStanding::DOCUMENTED,
                source: self::FAWRY . $page,
                readOn: self::READ_ON,
                names: [ProgrammeAt::ON_ITS_PAGE => $name],
                plans: PlansAreSeen::WHEN_PAYING,
            );
        }
    }

    /**
     * The call of the server and the page of Kashier are two lists of names. Only valU is written in both; the others get the name for the page from the
     * contract, in a field of the account. Its refunds are written for an order, and no page names a lender among them.
     */
    private function atKashier(): iterable
    {
        foreach ([
            LendingProgramme::VALU, LendingProgramme::SOUHOOLA, LendingProgramme::FORSA, LendingProgramme::CONTACT, LendingProgramme::MOGO, LendingProgramme::TRU,
            LendingProgramme::OCTO,
        ] as $programme) {
            $isNamedOnThePage = $programme === LendingProgramme::VALU;
            yield new ProgrammeAt(
                programme: $programme,
                gateway: 'kashier',
                standing: $isNamedOnThePage ? ProgrammeStanding::DOCUMENTED : ProgrammeStanding::NEEDS_THE_CONTRACT,
                source: self::KASHIER . 'direct-api/installment-plans',
                readOn: self::READ_ON,
                names: [ProgrammeAt::BY_THE_SERVER => $programme->value] + ($isNamedOnThePage ? [ProgrammeAt::ON_ITS_PAGE => $programme->value] : []),
                accountField: $isNamedOnThePage ? null : 'lender_names',
                plans: PlansAreSeen::WHEN_PAYING,
            );
        }
        yield new ProgrammeAt(
            programme: LendingProgramme::AMAN,
            gateway: 'kashier',
            standing: ProgrammeStanding::NEEDS_THE_CONTRACT,
            source: self::KASHIER . 'direct-api/kiosk-payments',
            readOn: self::READ_ON,
            names: [ProgrammeAt::BY_THE_SERVER => LendingProgramme::AMAN->value],
            accountField: 'lender_names',
        );
        yield new ProgrammeAt(
            programme: LendingProgramme::ERADA,
            gateway: 'kashier',
            standing: ProgrammeStanding::NEEDS_A_DOCUMENT,
            source: 'https://www.kashier.io/ar/installments',
            readOn: self::READ_ON,
        );
    }
}
