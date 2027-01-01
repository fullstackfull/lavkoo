<?php

namespace App\Services\Odoo\Documents\Dues;

use App\Enums\Odoo\DocumentKind;
use App\Models\CommissionInvoice;
use App\Models\Profile\ProfileStatement;
use App\Models\VendorLedgerEntry;
use App\Models\VendorSettlement;
use App\Services\Marketplace\VendorLedger;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Data\Due;
use App\Services\Odoo\Documents\Data\Movement;
use App\Services\Odoo\Documents\DayOfAMarket;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Payments\PaymentSteps;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reads what was settled with sellers and creators, each from the one paper two people agreed on, in the figures it carries. */
class DuesOfTheShop
{
    public const COMMISSION_INVOICE = 'vendor_settlement';

    public const CREATOR_STATEMENT = 'creator_statement';

    public const PAYOUT = 'payout';

    /** What a settlement says is due to the seller for its goods, before the commission, which has a paper of its own. */
    public const SELLER_EARNING = 'seller_earning';

    private const FOR_ITS_GOODS = [VendorLedgerEntry::TYPE_ORDER_EARNING, VendorLedgerEntry::TYPE_REFUND, VendorLedgerEntry::TYPE_DISCOUNT_SHARE];

    public function __construct(private readonly VendorLedger $ledger, private readonly LegalEntityRegistry $companies)
    {
    }

    public function due(LocalRef $of): ?Due
    {
        return match ($of->type) {
            self::COMMISSION_INVOICE => $this->commission(settlementId: (int) $of->id),
            self::CREATOR_STATEMENT => $this->creator(statementId: (int) $of->id),
            self::SELLER_EARNING => $this->earning(settlementId: (int) $of->id),
            default => null,
        };
    }

    /** The commission of a settlement, by the invoice the shop wrote for it. Without one there is no figure that was agreed, and none is made up. */
    private function commission(int $settlementId): ?Due
    {
        $paper = Schema::hasTable(CommissionInvoice::TABLE) ? CommissionInvoice::query()->where('settlement_id', $settlementId)->first() : null;
        if ($paper === null || $paper->seller_is !== 'seller') {
            return null;
        }
        $legalEntityId = $paper->legal_entity_id === null ? null : (int) $paper->legal_entity_id;

        return new Due(
            of: new LocalRef(type: self::COMMISSION_INVOICE, id: (string) $settlementId),
            kind: DocumentKind::SellerSettlement,
            partner: new LocalRef(type: 'seller', id: (string) $paper->seller_id),
            moveType: $paper->isACreditNote() ? 'out_refund' : 'out_invoice',
            setting: 'commission',
            net: Money::of($paper->net_amount)->abs(),
            tax: Money::of($paper->tax_amount)->abs(),
            currency: (string) $paper->currency,
            legalEntityId: $legalEntityId,
            day: $this->dayIn(legalEntityId: $legalEntityId, moment: (string) $paper->allocated_at),
            text: (string) $paper->settlement_reference,
            number: (string) $paper->formatted,
            stands: true,
            create: DocumentWrites::CREATE_COMMISSION_INVOICE,
            post: DocumentWrites::POST_COMMISSION_INVOICE,
        );
    }

    /** The sales of the settlement less what went back of them. Fees and corrections by hand are not goods, and wait for a person. */
    private function earning(int $settlementId): ?Due
    {
        $settlement = Schema::hasTable('vendor_settlements') ? VendorSettlement::query()->find($settlementId) : null;
        if ($settlement === null || $settlement->seller_is !== 'seller' || $settlement->approved_at === null) {
            return null;
        }
        $rows = DB::table('vendor_ledger_entries')->where('settlement_id', $settlementId)->whereIn('entry_type', self::FOR_ITS_GOODS)->get(['credit', 'debit']);
        $net = Money::sum($rows->map(static fn (object $row): Money => Money::of($row->credit)->minus((string) $row->debit))->all());
        if ($net->isZero()) {
            return null;
        }
        $legalEntityId = ((int) $settlement->legal_entity_id) ?: null;
        $labels = VendorLedgerEntry::query()->forSeller($settlement->seller_id)->distinct()->pluck('currency')->all();

        return new Due(
            of: new LocalRef(type: self::SELLER_EARNING, id: (string) $settlementId),
            kind: DocumentKind::SellerEarning,
            partner: new LocalRef(type: 'seller', id: (string) $settlement->seller_id),
            moveType: $net->isPositive() ? 'in_invoice' : 'in_refund',
            setting: 'seller_goods',
            net: $net->abs(),
            tax: Money::zero(),
            currency: $this->ledger->currenciesOf($labels, $settlement->seller_id)[(string) $settlement->currency] ?? (string) $settlement->currency,
            legalEntityId: $legalEntityId,
            day: $this->dayIn(legalEntityId: $legalEntityId, moment: $settlement->approved_at->toDateTimeString()),
            text: (string) $settlement->reference,
            number: null,
            stands: in_array($settlement->status, VendorSettlement::LOCKED_STATUSES, true),
            create: DocumentWrites::CREATE_SELLER_BILL,
            post: DocumentWrites::POST_SELLER_BILL,
        );
    }

    /** What an agreed statement says is to be paid. What it carries over is on the next one. */
    private function creator(int $statementId): ?Due
    {
        $statement = ProfileStatement::query()->find($statementId);
        if ($statement === null || $statement->approved_at === null) {
            return null;
        }
        $legalEntityId = $statement->legal_entity_id ?: null;

        return new Due(
            of: new LocalRef(type: self::CREATOR_STATEMENT, id: (string) $statementId),
            kind: DocumentKind::CreatorStatement,
            partner: new LocalRef(type: 'creator', id: (string) $statement->profile_id),
            moveType: 'in_invoice',
            setting: 'creator',
            net: Money::of((string) $statement->getRawOriginal('to_pay')),
            tax: Money::zero(),
            currency: $statement->currency,
            legalEntityId: $legalEntityId,
            day: $this->dayIn(legalEntityId: $legalEntityId, moment: $statement->approved_at->toDateTimeString()),
            text: $statement->reference,
            number: null,
            stands: in_array($statement->status, [ProfileStatement::APPROVED, ProfileStatement::PAID], true),
            create: DocumentWrites::CREATE_CREATOR_BILL,
            post: DocumentWrites::POST_CREATOR_BILL,
        );
    }

    /** Money that has left for a seller, or for a creator as two people wrote down. A payout that is only set aside is none yet. */
    public function payment(LocalRef $of, int $partnerId): ?Movement
    {
        [$amount, $currency, $day, $way] = match ($of->type) {
            self::PAYOUT => $this->payout(entryId: (int) $of->id),
            self::CREATOR_STATEMENT => $this->paidStatement(statementId: (int) $of->id),
            default => [null, '', '', ''],
        };

        return $amount === null ? null : new Movement(
            of: $of,
            kind: DocumentKind::Payout,
            type: PaymentSteps::GIVEN,
            partnerId: $partnerId,
            amount: $amount,
            currency: $currency,
            way: $way,
            day: $day,
            create: DocumentWrites::CREATE_PAYOUT,
            post: DocumentWrites::POST_PAYOUT,
            partnerType: Movement::SUPPLIER,
        );
    }

    /** Whose it is and of which company, or null where there is nothing of that kind. */
    public function partnerAndCompany(LocalRef $of): ?array
    {
        $row = match ($of->type) {
            self::PAYOUT => DB::table('vendor_ledger_entries')->where('id', $of->id)->where('seller_is', 'seller')->first(['seller_id', 'legal_entity_id']),
            self::CREATOR_STATEMENT => ProfileStatement::query()->toBase()->where('id', $of->id)->first(['profile_id', 'legal_entity_id']),
            default => null,
        };

        return $row === null ? null : [
            new LocalRef(type: isset($row->profile_id) ? 'creator' : 'seller', id: (string) ($row->profile_id ?? $row->seller_id)),
            ((int) $row->legal_entity_id) ?: null,
        ];
    }

    public function countryOf(?int $legalEntityId): ?string
    {
        return $legalEntityId === null ? null : $this->companies->byId($legalEntityId)?->country;
    }

    /** @return array{0: ?Money, 1: string, 2: string, 3: string} */
    private function payout(int $entryId): array
    {
        $entry = VendorLedgerEntry::query()->whereKey($entryId)->where(['entry_type' => VendorLedgerEntry::TYPE_PAYOUT, 'status' => VendorLedgerEntry::STATUS_PAID])->first();
        $amount = $entry === null ? null : Money::of((string) $entry->getRawOriginal('debit'))->minus((string) $entry->getRawOriginal('credit'));
        if ($amount === null || !$amount->isPositive()) {
            return [null, '', '', ''];
        }
        // Which money an old payout was in is not what its label says. The ledger knows how to read it.
        $labels = VendorLedgerEntry::query()->forSeller($entry->seller_id)->distinct()->pluck('currency')->all();

        return [
            $amount,
            $this->ledger->currenciesOf($labels, $entry->seller_id)[(string) $entry->currency],
            $this->dayIn(legalEntityId: $entry->legal_entity_id, moment: (string) $entry->updated_at),
            'seller_payout',
        ];
    }

    /** @return array{0: ?Money, 1: string, 2: string, 3: string} */
    private function paidStatement(int $statementId): array
    {
        $statement = ProfileStatement::query()->whereKey($statementId)->where('status', ProfileStatement::PAID)->first();

        return $statement === null
            ? [null, '', '', '']
            : [Money::of((string) $statement->getRawOriginal('to_pay')), $statement->currency, $statement->paid_on->toDateString(), 'creator_payout'];
    }

    private function dayIn(?int $legalEntityId, string $moment): string
    {
        return DayOfAMarket::of(moment: $moment, country: (string) $this->countryOf($legalEntityId));
    }
}
