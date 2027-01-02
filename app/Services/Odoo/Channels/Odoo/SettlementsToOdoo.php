<?php

namespace App\Services\Odoo\Channels\Odoo;

use App\Enums\Odoo\OdooDomain;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementLine;
use App\Models\SalesChannelEvent;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\SourceKind;
use App\Services\Odoo\Channels\Statements\FeesForTheCosts;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Contracts\DeclaresOdooWrites;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\NamesReferences;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooOperation;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Contracts\Container\Container;

/**
 * Writes the fees of an approved statement as a draft bill, where `document` was set to it for the scope with its partner, journal and products.
 *
 * Fees of an account that go to the ledger of the running costs are posted from there, so they are not billed here a second time: one way for each fee.
 */
final class SettlementsToOdoo implements DeclaresOdooWrites, TellsOdoo
{
    public const DRAFT_BILL = 'draft_bill';

    public function __construct(private readonly Container $container, private readonly ChannelMoney $switches, private readonly FeesForTheCosts $costs)
    {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Settlements;
    }

    public function hears(): array
    {
        return [StatementBook::APPROVED];
    }

    public function operations(): array
    {
        return [new OdooOperation(name: DraftBillOfFees::NAME, domain: OdooDomain::Settlements, model: DraftBillOfFees::MODEL, method: 'create')];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $statement = ChannelStatement::query()->inForce()->whereNotNull('approved_at')->with('source.account')->find((int) $event->of->id);
        if ($statement === null) {
            return;
        }
        // A person tied the bill they had written by hand, or ours is there already.
        $of = new LocalRef(type: 'channel_settlement', id: (string) $statement->id);
        if ($this->container->make(LinkBook::class)->remoteOf(scope: $scope, local: $of, model: DraftBillOfFees::MODEL) !== null) {
            return;
        }
        $this->holdUnless($this->switches->keepsStatements(), 'settlements_are_switched_off');
        if ($this->goesByTheCosts($statement)) {
            return;
        }
        $policies = $this->container->make(PolicyBook::class);
        $set = static fn (string $name): mixed => $policies->setting(scope: $scope, domain: OdooDomain::Settlements, name: $name);
        $this->holdUnless($statement->source->legal_entity_id === $scope->legalEntityId, 'settlement_is_of_another_company');
        $this->holdUnless($set('document') === self::DRAFT_BILL, 'settlement_document_not_chosen');
        $partner = (int) ($set('partners')[$statement->source->provider] ?? 0);
        $this->holdUnless($partner > 0, 'settlement_partner_not_chosen');
        $journal = (int) $set('journal');
        $this->holdUnless($journal > 0, 'settlement_journal_not_chosen');
        $lines = $this->linesOf(statement: $statement, products: (array) $set('products'), tax: $set('tax_of_fees') === null ? null : (int) $set('tax_of_fees'));
        if ($lines === []) {
            return;
        }
        $this->holdUnless($this->comesToWhatWasCharged(scope: $scope, lines: $lines, currency: $statement->currency), 'settlement_tax_is_not_what_was_charged');
        $currency = null;
        foreach ($this->container->make(ReadsOdoo::class)->all(scope: $scope, model: 'res.currency', where: [['name', '=', $statement->currency]], fields: ['name']) as $found) {
            $currency = $found->ref->id;
        }
        $this->holdUnless($currency !== null, 'settlement_currency_not_in_odoo');

        yield new DraftBillOfFees(
            of: $of, company: $scope->companyId, partner: $partner, journal: $journal, currency: $currency, currencyCode: $statement->currency, reference: $statement->number,
            mark: $this->container->make(NamesReferences::class)->referenceOf(scope: $scope, local: $of),
            day: ($statement->period_until ?? $statement->approved_at)->toDateString(), lines: $lines,
        );
    }

    /** An event that is answered with nothing counts as told for good. What only waits for a choice is held instead, and goes on by itself once it is made. */
    private function holdUnless(bool $isSo, string $reason): void
    {
        if (!$isSo) {
            throw new OdooStoppedHere($reason);
        }
    }

    /** The fees of a gateway and of a shipping company go there always: the payments settle the one against its estimate, and the statements of the other are booked where they are kept. */
    private function goesByTheCosts(ChannelStatement $statement): bool
    {
        if (!SourceKind::from($statement->source->kind)->isSettledHere()) {
            return true;
        }
        $account = $statement->source->account;

        return $account !== null && ($this->costs->comeByInterface($account) || $this->switches->tellsTheCosts()
            || SalesChannelEvent::query()->where('account_id', $account->id)->where('payload->meta->settlement_id', $statement->number)->where('event_type', 'like', 'finance.fee.%')->exists());
    }

    /**
     * @param array<string, int> $products of Odoo, by the kind of the fee
     * @return list<array{name: string, amount: Money, product: int, tax: ?int, charged: Money, charged_times: int}>
     * @throws OdooStoppedHere while a kind has no product, or a tax was charged and none was chosen for it
     */
    private function linesOf(ChannelStatement $statement, array $products, ?int $tax): array
    {
        $kinds = [...array_column(MovementKind::fees(), 'value'), MovementKind::FeeTax->value];
        $sums = ChannelStatementLine::query()->inForce()->where('statement_id', $statement->id)->whereIn('kind', $kinds)->toBase()
            ->selectRaw("kind, COALESCE(tax_of, '') AS tax_of_kind, SUM(amount) AS came_to, COUNT(tax_inside) AS with_tax_inside, COUNT(*) AS times")->groupBy('kind')->groupByRaw("COALESCE(tax_of, '')")
            // An approval holds for the values in their order, so the lines always stand in the same one.
            ->orderBy('kind')->orderByRaw("COALESCE(tax_of, '')")->get();
        $taxed = $sums->where('kind', MovementKind::FeeTax->value);
        $this->holdUnless($taxed->isEmpty() || $tax !== null, 'settlement_tax_not_chosen');
        $this->holdUnless(!$taxed->contains('tax_of_kind', '') && (int) $sums->sum('with_tax_inside') === 0, 'settlement_tax_of_which_fee');

        $lines = [];
        foreach ($sums->where('kind', '!=', MovementKind::FeeTax->value) as $sum) {
            $this->holdUnless(isset($products[$sum->kind]), 'settlement_product_not_chosen');
            $ofThisFee = $taxed->where('tax_of_kind', $sum->kind);
            $lines[] = [
                'name' => MovementKind::from($sum->kind)->inWords(), 'amount' => Money::of((string) $sum->came_to)->negated(), 'product' => (int) $products[$sum->kind],
                'tax' => $ofThisFee->isEmpty() ? null : $tax, 'charged' => Money::sum($ofThisFee->pluck('came_to')->map(strval(...)))->negated(), 'charged_times' => (int) $ofThisFee->sum('times'),
            ];
        }

        return $lines;
    }

    /**
     * Odoo works the tax out from the sum of a fee. Where that is not what the channel charged, by more than the half of a smallest coin each of its lines may have
     * been rounded by, the chosen tax is not the one of this fee, or only some of its lines were taxed: a person looks, and no tax is made up.
     *
     * @param list<array{amount: Money, tax: ?int, charged: Money, charged_times: int}> $lines
     */
    private function comesToWhatWasCharged(OdooScope $scope, array $lines, string $currency): bool
    {
        $taxed = array_filter($lines, static fn (array $line): bool => $line['tax'] !== null);
        if ($taxed === []) {
            return true;
        }
        $there = $this->container->make(ReadsOdoo::class)->one($scope, new RemoteRef(model: 'account.tax', id: reset($taxed)['tax']), ['amount_type', 'amount', 'price_include'])?->values;
        if ($there === null || $there['amount_type'] !== 'percent' || ($there['price_include'] ?? false) !== false) {
            return false;
        }
        $halfACoin = Money::of(1)->dividedBy((string) (2 * 10 ** $this->container->make(StorefrontCurrency::class)->decimalsOf($currency)));
        foreach ($taxed as $line) {
            $difference = $line['amount']->times((string) $there['amount'])->dividedBy('100')->minus($line['charged']);
            if ($difference->abs()->compareTo($halfACoin->times($line['charged_times'])) > 0) {
                return false;
            }
        }

        return true;
    }
}
