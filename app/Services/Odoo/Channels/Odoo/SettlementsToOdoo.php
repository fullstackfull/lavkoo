<?php

namespace App\Services\Odoo\Channels\Odoo;

use App\Enums\Odoo\OdooDomain;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementLine;
use App\Models\SalesChannelEvent;
use App\Services\Odoo\Channels\ChannelMoney;
use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\Statements\FeesForTheCosts;
use App\Services\Odoo\Channels\Statements\StatementBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Contracts\Container\Container;

/**
 * Writes the fees of an approved statement as a draft bill, where `document` was set to it for the scope with its partner, journal and products.
 *
 * Fees of an account that go to the ledger of the running costs are posted from there, so they are not billed here a second time: one way for each fee.
 */
final class SettlementsToOdoo implements TellsOdoo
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

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $statement = ChannelStatement::query()->inForce()->whereNotNull('approved_at')->with('source.account')->find((int) $event->of->id);
        $policies = $this->container->make(PolicyBook::class);
        $set = static fn (string $name): mixed => $policies->setting(scope: $scope, domain: OdooDomain::Settlements, name: $name);
        if ($statement === null || !$this->switches->keepsStatements() || $set('document') !== self::DRAFT_BILL || $statement->source->legal_entity_id !== $scope->legalEntityId || $this->goesByTheCosts($statement)) {
            return;
        }

        $partner = (int) ($set('partners')[$statement->source->provider] ?? 0);
        $journal = (int) $set('journal');
        $lines = $this->linesOf(statement: $statement, products: (array) $set('products'), tax: $set('tax_of_fees') === null ? null : (int) $set('tax_of_fees'));
        $currency = null;
        foreach ($this->container->make(ReadsOdoo::class)->all(scope: $scope, model: 'res.currency', where: [['name', '=', $statement->currency]], fields: ['name']) as $found) {
            $currency = $found->ref->id;
        }
        if ($partner === 0 || $journal === 0 || $currency === null || $lines === null || $lines === []) {
            return;
        }

        yield new DraftBillOfFees(
            of: new LocalRef(type: 'channel_settlement', id: (string) $statement->id, version: (string) $statement->approved_at->getTimestamp()),
            company: $scope->companyId, partner: $partner, journal: $journal, currency: $currency, reference: $statement->number,
            day: ($statement->period_until ?? $statement->approved_at)->toDateString(), lines: $lines,
        );
    }

    private function goesByTheCosts(ChannelStatement $statement): bool
    {
        $account = $statement->source->account;

        return $account !== null && ($this->costs->comeByInterface($account) || $this->switches->tellsTheCosts()
            || SalesChannelEvent::query()->where('account_id', $account->id)->where('payload->meta->settlement_id', $statement->number)->where('event_type', 'like', 'finance.fee.%')->exists());
    }

    /**
     * @param array<string, int> $products of Odoo, by the kind of the fee
     * @return list<array{name: string, amount: Money, product: int, tax: ?int}>|null null while a kind has no product, or a tax was charged and none was chosen for it
     */
    private function linesOf(ChannelStatement $statement, array $products, ?int $tax): ?array
    {
        $kinds = [...array_column(MovementKind::fees(), 'value'), MovementKind::FeeTax->value];
        $sums = ChannelStatementLine::query()->inForce()->where('statement_id', $statement->id)->whereIn('kind', $kinds)->toBase()
            ->selectRaw("kind, COALESCE(tax_of, '') AS tax_of_kind, SUM(amount) AS came_to, COUNT(tax_inside) AS with_tax_inside")->groupBy('kind')->groupByRaw("COALESCE(tax_of, '')")->get();
        $taxed = $sums->where('kind', MovementKind::FeeTax->value);
        if (($taxed->isNotEmpty() && $tax === null) || $taxed->contains('tax_of_kind', '') || $sums->sum('with_tax_inside') > 0) {
            return null;
        }

        $lines = [];
        foreach ($sums->where('kind', '!=', MovementKind::FeeTax->value) as $sum) {
            if (!isset($products[$sum->kind])) {
                return null;
            }
            $lines[] = [
                'name' => MovementKind::from($sum->kind)->inWords(), 'amount' => Money::of((string) $sum->came_to)->negated(), 'product' => (int) $products[$sum->kind],
                'tax' => $taxed->contains('tax_of_kind', $sum->kind) ? $tax : null,
            ];
        }

        return $lines;
    }
}
