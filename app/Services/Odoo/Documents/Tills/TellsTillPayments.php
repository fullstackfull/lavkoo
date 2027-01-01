<?php

namespace App\Services\Odoo\Documents\Tills;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\Data\Movement;
use App\Services\Odoo\Documents\Data\TakenMoney;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Invoicing\CustomerThere;
use App\Services\Odoo\Documents\Payments\PaymentSteps;
use App\Services\Odoo\Documents\Payments\TakenMoneyReader;
use App\Services\Odoo\Documents\Payments\WritesPaymentsDown;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\State\DocumentBook;
use App\Services\OperationalCosts\Support\Money;

/**
 * The money of a day of the tills: one payment for each way it was paid, set against the invoice of the day. It is what the tickets say. What was counted in a drawer is not
 * kept by the shop, so a difference at closing is neither told nor evened out.
 */
class TellsTillPayments implements TellsOdoo
{
    public const HEARS = [TellsTillDays::POSTED, RecordsMoney::ASKED_AGAIN];

    public function __construct(
        private readonly TillDays $days,
        private readonly TakenMoneyReader $taken,
        private readonly WritesPaymentsDown $payments,
        private readonly CustomerThere $customers,
        private readonly DocumentWrites $writes,
        private readonly DocumentBook $book,
        private readonly OpenChoices $openChoices,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Payments;
    }

    public function hears(): array
    {
        return self::HEARS;
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        return $this->openChoices->holding(scope: $scope, domain: $this->domain(), event: $event, steps: $this->documentsOf(scope: $scope, event: $event));
    }

    private function documentsOf(OdooScope $scope, ShopEvent $event): iterable
    {
        // The event names a part of a day. The day itself, which has no part in its name, is for the invoice.
        $part = new LocalRef(type: $event->of->type, id: $event->of->id);
        if ($part->type !== TillDays::TYPE || substr_count($part->id, '.') !== 2 || !$this->writes->isOpen(name: DocumentWrites::CREATE_PAYMENT, scope: $scope)) {
            return;
        }
        [$day, $currency] = explode('.', $part->id);
        if (!$this->payments->isSince(scope: $scope, day: $day)) {
            return;
        }

        try {
            $byWay = $this->byWay(scope: $scope, part: $part, currency: $currency);
            $partnerId = $this->customers->of(scope: $scope, customerId: null);
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: DocumentKind::Payment, of: $part, because: $because);

            return;
        }
        foreach ($byWay as $way => $amount) {
            yield from $this->payments->writeAndMatch(
                scope: $scope,
                movement: new Movement(
                    of: new LocalRef(type: $part->type, id: $part->id, line: $way),
                    kind: DocumentKind::Payment,
                    type: PaymentSteps::TAKEN,
                    partnerId: $partnerId,
                    amount: $amount,
                    currency: $currency,
                    way: $way,
                    day: $day,
                    create: DocumentWrites::CREATE_PAYMENT,
                    post: DocumentWrites::POST_PAYMENT,
                ),
                match: DocumentWrites::MATCH_PAYMENT,
                share: $amount,
                against: DocumentKind::TillSession,
                counterpart: $part,
            );
        }
    }

    /** @return array<string, Money> */
    private function byWay(OdooScope $scope, LocalRef $part, string $currency): array
    {
        $byWay = [];
        foreach ($this->days->ordersOf(scope: $scope, part: $part) as $order) {
            foreach ($this->taken->of(order: $order) as $one) {
                $this->refuseWhatIsNotTaken(one: $one, currency: $currency);
                $byWay[$one->way] = ($byWay[$one->way] ?? Money::zero())->plus($one->ofTheOrder);
            }
        }

        return $byWay;
    }

    private function refuseWhatIsNotTaken(TakenMoney $one, string $currency): void
    {
        if ($one->amount === null) {
            throw new DocumentWaits(reason: DocumentWaits::AUTHORISED_NOT_CAPTURED, about: $one->way);
        }
        if ($one->currency !== $currency) {
            throw new DocumentWaits(reason: DocumentWaits::PAID_IN_ANOTHER_CURRENCY, about: $one->way);
        }
    }
}
