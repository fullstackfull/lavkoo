<?php

namespace App\Services\Odoo\Documents\Payments;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\Data\Movement;
use App\Services\Odoo\Documents\DocumentStep;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;
use App\Services\Odoo\Documents\OdooAnswer;
use App\Services\OperationalCosts\Support\Money;

/** A payment that was taken or given back: written down, posted, and set against its invoice or its note. It writes down money that has moved and moves none. */
class PaymentSteps
{
    public const MODEL = 'account.payment';

    public const TAKEN = 'inbound';

    public const GIVEN = 'outbound';

    public const FIELDS = ['name', 'state', 'payment_type', 'partner_id', 'currency_id', 'company_id', 'amount', 'date', 'move_id', 'is_reconciled'];

    /** 17 keeps the reference in `ref`, 18 and 19 in `memo`. */
    private const MAY_FILL = ['payment_type', 'partner_type', 'partner_id', 'amount', 'currency_id', 'date', 'journal_id', 'payment_method_line_id', 'memo', 'ref'];

    private const POSTED = ['posted', 'in_process', 'paid'];

    private const GIVEN_UP = ['cancel', 'canceled', 'rejected'];

    public function __construct(private readonly ReadsOdoo $odoo, private readonly PolicyBook $policies, private readonly NamesReferences $references)
    {
    }

    public function create(OdooScope $scope, Movement $movement, int $currencyId): DocumentStep
    {
        [$type, $partnerId, $amount, $way] = [$movement->type, $movement->partnerId, $movement->amount, $movement->way];
        $reference = $this->references->referenceOf($scope, $movement->of);
        $field = $this->odoo->has($scope, self::MODEL, ['memo']) ? 'memo' : 'ref';
        $methodLine = (int) $this->setting(scope: $scope, type: $type, name: 'method_line', way: $way);

        return new DocumentStep(
            name: $movement->create,
            domain: OdooDomain::Payments,
            model: self::MODEL,
            method: 'create',
            of: $movement->of,
            mayFill: self::MAY_FILL,
            values: [
                'payment_type' => $type,
                'partner_type' => $movement->partnerType,
                'partner_id' => $partnerId,
                'amount' => (string) $amount,
                'currency_id' => $currencyId,
                'date' => $movement->day,
                'journal_id' => $this->journal(scope: $scope, type: $type, way: $way),
                $field => $reference,
            ] + ($methodLine > 0 ? ['payment_method_line_id' => $methodLine] : []),
            foundBy: [[$field, '=', $reference], ['payment_type', '=', $type], ['company_id', '=', $scope->companyId], ['state', 'not in', self::GIVEN_UP]],
            isThis: static fn (RemoteRecord $found): bool => OdooAnswer::text(record: $found, field: 'payment_type') === $type
                && OdooAnswer::id(record: $found, field: 'partner_id') === $partnerId
                && OdooAnswer::id(record: $found, field: 'currency_id') === $currencyId
                && OdooAnswer::money(record: $found, field: 'amount')?->equals($amount) === true,
            comparedBy: [],
            amount: $amount,
            currency: $movement->currency,
        );
    }

    /** The amount is the version of a posting, so an approval that was given for one amount never posts another. */
    public function post(OdooScope $scope, Movement $movement, RemoteRecord $draft): DocumentStep
    {
        [$of, $amount, $currency] = [$movement->of, $movement->amount, $movement->currency];

        return new DocumentStep(
            name: $movement->post,
            domain: OdooDomain::Payments,
            model: self::MODEL,
            method: 'action_post',
            of: new LocalRef(type: $of->type, id: $of->id, line: $of->line, version: "{$amount} {$currency}"),
            mayFill: [],
            values: [],
            foundBy: [['id', '=', $draft->ref->id], ['state', 'in', self::POSTED]],
            isThis: static fn (RemoteRecord $found): bool => $found->ref->id === $draft->ref->id
                && OdooAnswer::money(record: $found, field: 'amount')?->equals($amount) === true,
            comparedBy: ['amount'],
            amount: $amount,
            currency: $currency,
            on: $draft->ref,
            approval: $this->policies->setting($scope, OdooDomain::Payments, 'post_without_asking') === true ? null : $movement->post,
        );
    }

    /**
     * Sets a posted payment against the document it is of. Null where that is done.
     *
     * Odoo takes as much as both have open, so it is asked only where that is the very share of this document, or where an edit made the document smaller than
     * the payment, which pays nothing else.
     *
     * @param LocalRef $of the payment, with the document as its line: one payment is set against several, and one document takes several payments
     * @param bool $isAllOfIt the payment is for this document alone
     */
    public function match(string $name, OdooScope $scope, LocalRef $of, RemoteRecord $payment, RemoteRef $document, Money $share, string $currency, bool $isAllOfIt): ?DocumentStep
    {
        [$ofTheDocument, $side] = OdooAnswer::text(record: $payment, field: 'payment_type') === self::TAKEN
            ? ['matched_credit_ids', 'credit_move_id']
            : ['matched_debit_ids', 'debit_move_id'];
        $isMatched = [['id', '=', $document->id], ["line_ids.{$ofTheDocument}.{$side}.payment_id", '=', $payment->ref->id]];
        $there = $this->odoo->one($scope, $document, InvoiceSteps::FIELDS);
        $open = $there === null ? null : OdooAnswer::money(record: $there, field: 'amount_residual');
        if ($open === null || $open->isZero() || $this->odoo->count($scope, InvoiceSteps::MODEL, $isMatched) > 0) {
            return null;
        }
        $line = $this->openLineOf(scope: $scope, payment: $payment);
        $ofThePayment = OdooAnswer::money(record: $line, field: 'amount_residual_currency')?->abs() ?? Money::zero();
        $isPaidTooMuch = $isAllOfIt && $ofThePayment->equals($share) && $share->compareTo($open) > 0 && OdooAnswer::money(record: $there, field: 'amount_total')?->equals($open) === true;
        if (!$isPaidTooMuch && !$open->min($ofThePayment)->equals($share)) {
            throw new DocumentWaits(reason: DocumentWaits::SHARE_IS_ANOTHER, about: (string) $document->id);
        }

        return new DocumentStep(
            name: $name,
            domain: OdooDomain::Payments,
            model: InvoiceSteps::MODEL,
            method: 'js_assign_outstanding_line',
            of: $of,
            mayFill: ['line_id'],
            values: ['line_id' => $line->ref->id],
            foundBy: $isMatched,
            isThis: static fn (RemoteRecord $found): bool => $found->ref->id === $document->id,
            comparedBy: [],
            amount: $share,
            currency: $currency,
            on: $document,
        );
    }

    /** Sets money that came in against money that went out of the same customer, which is how a top-up becomes the balance of a wallet. Null where that is done. */
    public function matchTwo(string $name, OdooScope $scope, LocalRef $of, RemoteRecord $taken, RemoteRecord $given, Money $amount, string $currency): ?DocumentStep
    {
        $entry = OdooAnswer::id(record: $given, field: 'move_id') ?? throw new DocumentWaits(reason: DocumentWaits::NO_OPEN_LINE_THERE, about: (string) $given->ref->id);
        $isMatched = [['id', '=', $entry], ['line_ids.matched_credit_ids.credit_move_id.payment_id', '=', $taken->ref->id]];
        if ($this->odoo->count($scope, InvoiceSteps::MODEL, $isMatched) > 0) {
            return null;
        }
        foreach ([$taken, $given] as $one) {
            if (OdooAnswer::money(record: $this->openLineOf(scope: $scope, payment: $one), field: 'amount_residual_currency')?->abs()->equals($amount) !== true) {
                throw new DocumentWaits(reason: DocumentWaits::SHARE_IS_ANOTHER, about: (string) $one->ref->id);
            }
        }

        return new DocumentStep(
            name: $name,
            domain: OdooDomain::Payments,
            model: InvoiceSteps::MODEL,
            method: 'js_assign_outstanding_line',
            of: $of,
            mayFill: ['line_id'],
            values: ['line_id' => $this->openLineOf(scope: $scope, payment: $taken)->ref->id],
            foundBy: $isMatched,
            isThis: static fn (RemoteRecord $found): bool => $found->ref->id === $entry,
            comparedBy: [],
            amount: $amount,
            currency: $currency,
            on: new RemoteRef(model: InvoiceSteps::MODEL, id: $entry),
        );
    }

    public function read(OdooScope $scope, RemoteRef $payment): ?RemoteRecord
    {
        return $this->odoo->one($scope, $payment, self::FIELDS);
    }

    public function isPosted(RemoteRecord $payment): bool
    {
        return in_array(OdooAnswer::text(record: $payment, field: 'state'), self::POSTED, true);
    }

    /** From 18 on a payment whose journal has no account for money on its way writes no entry, and then there is no line to set against anything. */
    private function openLineOf(OdooScope $scope, RemoteRecord $payment): RemoteRecord
    {
        $where = [['payment_id', '=', $payment->ref->id], ['account_type', 'in', ['asset_receivable', 'liability_payable']], ['parent_state', '=', 'posted'], ['reconciled', '=', false]];
        foreach ($this->odoo->all($scope, 'account.move.line', $where, ['amount_residual_currency', 'payment_id']) as $line) {
            return $line;
        }

        throw new DocumentWaits(reason: DocumentWaits::NO_OPEN_LINE_THERE, about: (string) $payment->ref->id);
    }

    private function journal(OdooScope $scope, string $type, string $way): int
    {
        $journal = (int) $this->setting(scope: $scope, type: $type, name: 'journal', way: $way);

        return $journal > 0 ? $journal : throw new DocumentWaits(reason: DocumentWaits::NO_JOURNAL, about: $way);
    }

    /** What is given back goes out of the journal it came into, unless the scope names another for it. */
    private function setting(OdooScope $scope, string $type, string $name, string $way): mixed
    {
        $ofRefunds = $type === self::GIVEN ? $this->policies->setting($scope, OdooDomain::Payments, "refund_{$name}.{$way}") : null;
        if ($type === self::GIVEN && $name === 'method_line') {
            return $ofRefunds;
        }

        return $ofRefunds ?? $this->policies->setting($scope, OdooDomain::Payments, "{$name}.{$way}");
    }
}
