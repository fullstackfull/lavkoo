<?php

namespace App\Services\Odoo\Documents\Matching;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Models\OdooDocument;
use App\Services\Odoo\Contracts\GivesRowsToMatch;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;
use App\Services\Odoo\Documents\OdooAnswer;
use App\Services\Odoo\Documents\Tills\TillDays;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;

/** The days of the tills: what their tickets come to, beside the invoice each day was told in. It only reads. */
class TillDaysToMatch implements GivesRowsToMatch
{
    public function __construct(private readonly TillDays $days, private readonly ReadsOdoo $odoo)
    {
    }

    public function kind(): string
    {
        return 'till_days';
    }

    public function needsSides(): array
    {
        return ['shop', 'odoo'];
    }

    public function rows(OdooScope $scope, MatchingPeriod $period): iterable
    {
        $parts = OdooDocument::query()->where('scope_id', $scope->id)->where('kind', DocumentKind::TillTicket)->distinct()->pluck('reference')
            ->filter(static fn (string $part): bool => ($day = strtok($part, '.')) >= $period->from && $day <= $period->until)->sort()->values();

        return $this->both(scope: $scope, parts: $parts);
    }

    public function rowsOf(OdooScope $scope, LocalRef $local): iterable
    {
        return $this->both(scope: $scope, parts: match ($local->type) {
            TillDays::TYPE => collect([$local->id]),
            'order' => OdooDocument::query()->where(['scope_id' => $scope->id, 'kind' => DocumentKind::TillTicket->value, 'order_id' => $local->id])->pluck('reference'),
            default => collect(),
        });
    }

    /**
     * @param Collection<int, string> $parts
     * @return iterable<MatchingRow>
     */
    private function both(OdooScope $scope, Collection $parts): iterable
    {
        foreach ($parts as $id) {
            $part = new LocalRef(type: TillDays::TYPE, id: $id);
            [$day, $currency] = explode('.', $id);
            yield new MatchingRow(
                side: 'shop', event: TillDays::TYPE . ":{$id}", reference: $id, currency: $currency, amount: $this->days->standsAt(scope: $scope, part: $part)->toStorage(), happenedOn: $day,
                figures: ['document' => 'invoice', 'quantity' => (string) $this->days->ticketsOf(scope: $scope, part: $part)->count()], local: $part,
            );
            $document = OdooDocument::query()->where(['scope_id' => $scope->id, 'kind' => DocumentKind::TillSession->value, 'ref_id' => $id])->where('state', '!=', DocumentState::Cancelled)->whereNotNull('odoo_id')->first();
            $there = $document === null ? null : $this->odoo->one($scope, new RemoteRef(model: InvoiceSteps::MODEL, id: $document->odoo_id), InvoiceSteps::FIELDS);
            if ($there !== null) {
                $figure = static fn (string $field): string => (OdooAnswer::money(record: $there, field: $field) ?? Money::zero())->toStorage();
                yield new MatchingRow(
                    side: 'odoo', event: TillDays::TYPE . ":{$id}", reference: OdooAnswer::text(record: $there, field: 'name') ?? '', currency: OdooAnswer::name(record: $there, field: 'currency_id') ?? '',
                    amount: $figure('amount_total'), happenedOn: OdooAnswer::day(record: $there, field: 'invoice_date') ?? '',
                    figures: ['document' => 'invoice', 'net' => $figure('amount_untaxed'), 'tax' => $figure('amount_tax'), 'open' => $figure('amount_residual')],
                    local: $part, remote: $there->ref, isFinal: OdooAnswer::text(record: $there, field: 'state') === 'posted',
                );
            }
        }
    }
}
