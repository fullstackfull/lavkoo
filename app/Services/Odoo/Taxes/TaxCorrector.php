<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\TaxGap;
use App\Enums\Odoo\TaxTreatment;
use App\Models\OdooTaxDecision;
use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The tax given back with a line, by the treatment the line was sold or bought under and not by today's rule. Each part is worked out from the whole
 * given back so far, so that parts returned one after another add up to exactly the tax of the original and never to more.
 */
class TaxCorrector
{
    public function __construct(private readonly TaxDecisionBook $book)
    {
    }

    /**
     * @param string $amount what is given back of the line's price, on the side it was priced on: with its tax if the price held it, else without
     * @return Collection<int, OdooTaxDecision> the same rows when it is asked again; empty when the original was never asked about
     */
    public function correct(int $legalEntityId, LocalRef $original, LocalRef $correction, string $amount, string $taxDate): Collection
    {
        return DB::transaction(function () use ($legalEntityId, $original, $correction, $amount, $taxDate): Collection {
            $originals = OdooTaxDecision::query()
                ->standing()
                ->ofDocument($legalEntityId, $original->type, $original->id)
                ->where('ref_line', $original->line)
                ->whereNull('corrects_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $standing = $this->book->rowsOf(legalEntityId: $legalEntityId, of: $correction);

            foreach ($originals as $decided) {
                $kept = $standing->first(static fn (OdooTaxDecision $row): bool => $row->tax_kind === $decided->tax_kind);
                if ($kept?->treatment->isDecided() === true) {
                    continue;
                }
                OdooTaxDecision::query()->updateOrCreate(
                    $this->book->key($legalEntityId, $correction) + ['tax_kind' => $decided->tax_kind->value],
                    $this->values(original: $decided, correction: $correction, amount: Money::of($amount), taxDate: $taxDate),
                );
            }

            return $this->book->rowsOf(legalEntityId: $legalEntityId, of: $correction);
        }, attempts: 3);
    }

    /** @return array<string, mixed> */
    private function values(OdooTaxDecision $original, LocalRef $correction, Money $amount, string $taxDate): array
    {
        $gap = $original->treatment->isDecided() ? null : TaxGap::OriginalNotDecided;
        $before = OdooTaxDecision::query()
            ->whereIn('corrects_id', $this->everyVersionOf($original))
            ->where('treatment', '!=', TaxTreatment::NotDecided->value)
            ->get();
        $givenBack = Money::sum($before->pluck('priced'))->plus($amount);
        if ($gap === null && ($amount->isNegative() || $givenBack->compareTo((string) $original->priced) > 0)) {
            $gap = TaxGap::MoreThanTheOriginal;
        }

        $figures = ['net' => null, 'tax' => null, 'deductible' => null, 'not_deductible' => null];
        if ($gap === null) {
            foreach (['tax', 'deductible'] as $figure) {
                $figures[$figure] = $this->share(original: $original, figure: $figure, givenBack: $givenBack, before: $before)?->toStorage();
            }
            $figures['not_deductible'] = $figures['deductible'] === null ? null : Money::of($figures['tax'])->minus($figures['deductible'])->toStorage();
            $figures['net'] = $this->net(original: $original, amount: $amount, givenBack: $givenBack, before: $before)->toStorage();
        }

        return $figures + [
            'channel' => $original->channel,
            'subject' => $original->subject,
            'country' => $original->country,
            'direction' => $original->direction->value,
            'treatment' => $gap === null ? $original->treatment->value : TaxTreatment::NotDecided->value,
            'missing' => $gap?->value,
            'rule_id' => $original->rule_id,
            'rule_code' => $original->rule_code,
            'rule' => $original->rule,
            'registration_id' => $original->registration_id,
            'tax_date' => $taxDate,
            'currency' => $original->currency,
            'decimals' => $original->decimals,
            'price_includes_tax' => $original->price_includes_tax,
            'priced' => $amount->toStorage(),
            'facts' => ['original' => $original->id, 'is_late' => $this->isLate(original: $original, taxDate: $taxDate)] + ($original->facts ?? []),
            'fingerprint' => hash('sha256', implode('|', [$original->fingerprint, $correction->type, $correction->id, $correction->line, $amount->toStorage()])),
            'corrects_id' => $original->id,
            'decided_at' => $gap === null ? now() : null,
        ];
    }

    /** What was given back before an order was edited still counts after it. */
    private function everyVersionOf(OdooTaxDecision $original): Builder
    {
        return OdooTaxDecision::query()
            ->ofDocument($original->legal_entity_id, $original->ref_type, $original->ref_id)
            ->where('ref_line', $original->ref_line)
            ->where('tax_kind', $original->tax_kind->value)
            ->select('id');
    }

    /** @param Collection<int, OdooTaxDecision> $before */
    private function share(OdooTaxDecision $original, string $figure, Money $givenBack, Collection $before): ?Money
    {
        if ($original->{$figure} === null) {
            return null;
        }
        $priced = Money::of((string) $original->priced);
        $whole = $priced->isZero() || $givenBack->equals($priced)
            ? Money::of((string) $original->{$figure})
            : Money::of((string) $original->{$figure})->times($givenBack)->dividedBy($priced, scale: 24)->round((int) $original->decimals);

        return $whole->minus(Money::sum($before->pluck($figure)));
    }

    /** What is left of the amount once the taxes the price held are taken out, in the same proportion as they were in the original. @param Collection<int, OdooTaxDecision> $before */
    private function net(OdooTaxDecision $original, Money $amount, Money $givenBack, Collection $before): Money
    {
        $priced = Money::of((string) $original->priced);
        $taxesInside = $priced->minus((string) $original->net);
        if ($taxesInside->isZero()) {
            return $amount;
        }
        $insideSoFar = $givenBack->equals($priced)
            ? $taxesInside
            : $taxesInside->times($givenBack)->dividedBy($priced, scale: 24)->round((int) $original->decimals);
        $insideBefore = Money::sum($before->pluck('priced'))->minus(Money::sum($before->pluck('net')));

        return $amount->minus($insideSoFar->minus($insideBefore));
    }

    private function isLate(OdooTaxDecision $original, string $taxDate): ?bool
    {
        $days = $original->rule['correction_days'] ?? null;

        return $days === null || $original->tax_date === null ? null : Carbon::parse($taxDate)->gt($original->tax_date->copy()->addDays((int) $days));
    }
}
