<?php

namespace App\Services\Odoo\Taxes\Matching;

use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxTreatment;
use App\Models\OdooTaxDecision;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Taxes\Sources\ChannelOrderTaxes;
use App\Services\Odoo\Taxes\Sources\OrderTaxes;
use App\Services\Odoo\Taxes\Sources\RefundTaxes;
use App\Services\Odoo\Taxes\TaxSwitches;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The tax of every document on both sides: what was decided here, and what the tax lines of its entry in Odoo hold. A document that is not decided here
 * gives a row that is not final, so that it is never called matched.
 */
class TaxesToMatch implements GivesRowsToMatch
{
    private const MOVE = 'account.move';
    private const TYPES = [OrderTaxes::TYPE, ChannelOrderTaxes::TYPE, RefundTaxes::TYPE, 'supplier_bill'];
    private const MOVES_WITH_TAX = ['out_invoice', 'out_refund', 'out_receipt', 'in_invoice', 'in_refund', 'in_receipt'];

    /** Odoo writes the tax of a sale as a credit, which is negative there. */
    private const CREDIT = ['out_invoice', 'out_receipt', 'in_refund'];

    public function __construct(private readonly ReadsOdoo $odoo, private readonly LinkBook $links, private readonly TaxSwitches $switches)
    {
    }

    public function kind(): string
    {
        return 'taxes';
    }

    public function needsSides(): array
    {
        return ['shop', 'odoo'];
    }

    public function rows(OdooScope $scope, MatchingPeriod $period): iterable
    {
        if (!$this->switches->isOn(TaxSwitches::COMPARE, $scope->legalEntityId)) {
            return;
        }
        $given = [];
        $inThePeriod = $this->decisions($scope)->whereDate('tax_date', '>=', $period->from)->whereDate('tax_date', '<=', $period->until)
            ->select('ref_type', 'ref_id')->distinct()->orderBy('ref_type')->orderBy('ref_id')->toBase()->get();
        foreach ($inThePeriod as $document) {
            $given[$document->ref_type . ':' . $document->ref_id] = true;
            yield from $this->rowsOf($scope, new LocalRef(type: $document->ref_type, id: (string) $document->ref_id));
        }

        $moves = $this->odoo->all($scope, self::MOVE, [['date', '>=', $period->from], ['date', '<=', $period->until], ['move_type', 'in', self::MOVES_WITH_TAX]], ['name', 'move_type', 'state', 'date']);
        foreach ($moves as $move) {
            $local = $this->localOf($scope, $move->ref);
            if ($local === null) {
                yield $this->rowOfTheMove($scope, $move->ref, $move->values, null);
                continue;
            }
            $event = $local->type . ':' . $local->id;
            if (!isset($given[$event])) {
                $given[$event] = true;
                yield from $this->rowsOf($scope, $local);
            }
        }
    }

    public function rowsOf(OdooScope $scope, LocalRef $local): iterable
    {
        if (!$this->switches->isOn(TaxSwitches::COMPARE, $scope->legalEntityId)) {
            return;
        }
        $decisions = $this->decisions($scope)->where('ref_type', $local->type)->where('ref_id', $local->id)->get();
        if ($decisions->isNotEmpty()) {
            yield $this->rowOfTheShop($local, $decisions);
        }
        $remote = $this->links->remoteOf($scope, new LocalRef(type: $local->type, id: $local->id), self::MOVE);
        $move = $remote === null ? null : $this->odoo->one($scope, $remote, ['name', 'move_type', 'state', 'date']);
        if ($move !== null) {
            yield $this->rowOfTheMove($scope, $remote, $move->values, new LocalRef(type: $local->type, id: $local->id));
        }
    }

    /** @param Collection<int, OdooTaxDecision> $decisions */
    private function rowOfTheShop(LocalRef $local, Collection $decisions): MatchingRow
    {
        $isDecided = $decisions->every(static fn (OdooTaxDecision $row): bool => $row->treatment !== TaxTreatment::NotDecided);
        $first = $decisions->first();
        $isGivenBack = $first->corrects_id !== null;
        $signed = static fn (Money $amount): string => ($isGivenBack ? $amount->negated() : $amount)->toStorage();
        $tax = Money::sum($decisions->pluck('tax'));
        $net = Money::sum($decisions->pluck('net'));

        return new MatchingRow(
            side: 'shop',
            event: $local->type . ':' . $local->id,
            reference: $local->type . ' ' . $local->id,
            currency: $first->currency,
            amount: $signed($tax),
            happenedOn: (string) $first->tax_date?->format('Y-m-d'),
            // Not decided is no evidence: neither figure is given, so that nobody reads a zero into it.
            figures: $isDecided ? ['tax' => $signed($tax), 'net' => $signed($net), 'tax_class' => $decisions->pluck('rule_code')->filter()->unique()->sort()->implode(', ')] : [],
            local: new LocalRef(type: $local->type, id: $local->id),
            isFinal: $isDecided,
        );
    }

    /** @param array<string, mixed> $move */
    private function rowOfTheMove(OdooScope $scope, RemoteRef $remote, array $move, ?LocalRef $local): MatchingRow
    {
        $sign = in_array($move['move_type'], self::CREDIT, true) ? -1 : 1;
        $isRefund = str_ends_with((string) $move['move_type'], '_refund');
        $amounts = ['tax' => Money::zero(), 'net' => Money::zero()];
        $currency = '';
        foreach ($this->odoo->all($scope, 'account.move.line', [['move_id', '=', $remote->id]], ['amount_currency', 'currency_id', 'tax_line_id', 'display_type']) as $line) {
            $currency = is_array($line->values['currency_id'] ?? null) ? (string) $line->values['currency_id'][1] : $currency;
            $figure = match (true) {
                ($line->values['tax_line_id'] ?? false) !== false => 'tax',
                ($line->values['display_type'] ?? null) === 'product' => 'net',
                default => null,
            };
            if ($figure !== null) {
                $amounts[$figure] = $amounts[$figure]->plus(Money::of((string) $line->values['amount_currency'])->times($sign));
            }
        }
        // Money going back is written below zero on both sides.
        $signed = static fn (Money $amount): string => ($isRefund ? $amount->negated() : $amount)->toStorage();

        return new MatchingRow(
            side: 'odoo',
            event: $local === null ? 'odoo:' . self::MOVE . ':' . $remote->id : $local->type . ':' . $local->id,
            reference: (string) ($move['name'] ?? ''),
            currency: $currency,
            amount: $signed($amounts['tax']),
            happenedOn: (string) ($move['date'] ?? ''),
            figures: ['tax' => $signed($amounts['tax']), 'net' => $signed($amounts['net'])],
            local: $local,
            remote: $remote,
            isFinal: ($move['state'] ?? null) === 'posted',
        );
    }

    private function localOf(OdooScope $scope, RemoteRef $remote): ?LocalRef
    {
        foreach (self::TYPES as $type) {
            $local = $this->links->localOf($scope, $remote, $type);
            if ($local !== null) {
                return $local;
            }
        }

        return null;
    }

    private function decisions(OdooScope $scope): Builder
    {
        return OdooTaxDecision::query()->standing()->where('legal_entity_id', (int) $scope->legalEntityId)->where('tax_kind', TaxKind::Consumption->value);
    }
}
