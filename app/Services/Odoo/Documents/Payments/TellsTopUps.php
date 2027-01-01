<?php

namespace App\Services\Odoo\Documents\Payments;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\Data\Movement;
use App\Services\Odoo\Documents\DayOfAMarket;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Invoicing\CustomerThere;
use App\Services\Odoo\Documents\Recording\RecordsDues;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\State\DocumentBook;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A wallet that was topped up: the money the gateway took, and the same amount put into the journal of the wallets, set against each other. Nothing is sold, so nothing is
 * earned: the sale is the order the wallet pays later. What the shop adds as a present is not in it.
 */
class TellsTopUps implements TellsOdoo
{
    public const TYPE = 'wallet_top_up';

    private const TAKEN = 'taken';

    private const PUT_IN = 'put_in';

    public function __construct(
        private readonly CustomerThere $customers,
        private readonly WritesPaymentsDown $payments,
        private readonly PaymentSteps $steps,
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
        return [RecordsDues::TOPPED_UP, RecordsMoney::ASKED_AGAIN];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        return $this->openChoices->holding(scope: $scope, domain: $this->domain(), event: $event, steps: $this->documentsOf(scope: $scope, event: $event));
    }

    private function documentsOf(OdooScope $scope, ShopEvent $event): iterable
    {
        $topUp = $event->of->type === self::TYPE && $this->writes->isOpen(name: DocumentWrites::CREATE_TOP_UP, scope: $scope) ? $this->read(id: (int) $event->of->id) : null;
        if ($topUp === null) {
            return;
        }

        $taken = new LocalRef(type: self::TYPE, id: (string) $topUp->id, line: self::TAKEN);
        try {
            $day = DayOfAMarket::of(moment: (string) $topUp->created_at, country: (string) $topUp->storefront_country);
            if (!$this->payments->isSince(scope: $scope, day: $day)) {
                return;
            }
            self::mustBeOf(scope: $scope, topUp: $topUp);
            $partnerId = $this->customers->of(scope: $scope, customerId: (int) $topUp->user_id);
            $movement = static fn (LocalRef $of, string $type, string $way): Movement => new Movement(
                of: $of,
                kind: DocumentKind::WalletEntry,
                type: $type,
                partnerId: $partnerId,
                amount: Money::of($topUp->payment_amount),
                currency: (string) $topUp->currency_code,
                way: $way,
                day: $day,
                create: DocumentWrites::CREATE_TOP_UP,
                post: DocumentWrites::POST_TOP_UP,
            );
            $came = yield from $this->payments->writeDown(scope: $scope, movement: $movement($taken, PaymentSteps::TAKEN, (string) $topUp->payment_method));
            if ($came === null) {
                return;
            }
            $putIn = $movement(new LocalRef(type: self::TYPE, id: (string) $topUp->id, line: self::PUT_IN), PaymentSteps::GIVEN, TakenMoneyReader::WALLET);
            $held = yield from $this->payments->writeDown(scope: $scope, movement: $putIn);
            if ($held === null || !$this->writes->isOpen(name: DocumentWrites::MATCH_TOP_UP, scope: $scope)) {
                return;
            }
            $step = $this->steps->matchTwo(name: DocumentWrites::MATCH_TOP_UP, scope: $scope, of: $taken, taken: $came, given: $held, amount: $putIn->amount, currency: $putIn->currency);
            if ($step !== null) {
                yield $step;
            }
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: DocumentKind::WalletEntry, of: $taken, because: $because);
        }
    }

    /** Null until the wallet has it: a payment that was taken and not credited is held for the customer and is no top-up yet. */
    private function read(int $id): ?object
    {
        return Schema::hasTable('wallet_top_ups')
            ? DB::table('wallet_top_ups')
                ->join('wallet_transactions', 'wallet_transactions.id', '=', 'wallet_top_ups.wallet_transaction_id')
                ->join('payment_requests', 'payment_requests.id', '=', 'wallet_top_ups.payment_request_id')
                ->where('wallet_top_ups.id', $id)
                ->first([
                    'wallet_top_ups.id', 'wallet_top_ups.user_id', 'wallet_top_ups.created_at', 'wallet_transactions.storefront_country', 'wallet_transactions.legal_entity_id',
                    'payment_requests.payment_amount', 'payment_requests.currency_code', 'payment_requests.payment_method',
                ])
            : null;
    }

    private static function mustBeOf(OdooScope $scope, object $topUp): void
    {
        $legalEntityId = ((int) $topUp->legal_entity_id) ?: null;
        if ($scope->legalEntityId !== null && $legalEntityId !== $scope->legalEntityId) {
            throw new DocumentWaits(reason: $legalEntityId === null ? DocumentWaits::COMPANY_NOT_NAMED : DocumentWaits::COMPANY_IS_ANOTHER);
        }
    }
}
