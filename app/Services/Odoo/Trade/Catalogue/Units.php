<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Models\Odoo\TradeUnit;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;

/** Turns a quantity of one unit of Odoo into another, exactly, or says that it cannot. */
final readonly class Units
{
    private const WORKED_OUT_WITH = 24;

    public function __construct(private LinkBook $links)
    {
    }

    /** A dozen is twelve pieces, and never a figure near twelve: null where the two are not of one family, or no decimal of `$decimals` places says it. */
    public function convert(OdooScope $scope, string $quantity, int $from, int $to, int $decimals = 0): ?string
    {
        if ($from === $to) {
            return $this->said(numerator: $quantity, denominator: '1', decimals: $decimals);
        }
        $units = TradeUnit::where('scope_id', $scope->id)->whereIn('remote_id', [$from, $to])->get()->keyBy('remote_id');
        if (!$units->has($from) || !$units->has($to) || $units[$from]->family !== $units[$to]->family) {
            return null;
        }

        return $this->said(
            numerator: bcmul(bcmul($quantity, (string) $units[$from]->numerator, self::WORKED_OUT_WITH), (string) $units[$to]->denominator, self::WORKED_OUT_WITH),
            denominator: bcmul((string) $units[$from]->denominator, (string) $units[$to]->numerator, self::WORKED_OUT_WITH),
            decimals: $decimals,
        );
    }

    /** Pieces of the shop in a quantity of Odoo; the shop counts whole ones. */
    public function piecesOf(OdooScope $scope, string $shopUnit, string $quantity, int $from): ?string
    {
        $unit = $this->links->remoteOf(scope: $scope, local: new LocalRef(type: 'unit', id: $shopUnit), model: 'uom.uom');

        return $unit === null ? null : $this->convert(scope: $scope, quantity: $quantity, from: $from, to: $unit->id);
    }

    public static function plain(string $amount): string
    {
        $amount = str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount;

        return $amount === '' || $amount === '-0' ? '0' : $amount;
    }

    private function said(string $numerator, string $denominator, int $decimals): ?string
    {
        if (bccomp($denominator, '0', self::WORKED_OUT_WITH) === 0) {
            return null;
        }
        $answer = bcdiv($numerator, $denominator, $decimals);

        return bccomp(bcmul($answer, $denominator, self::WORKED_OUT_WITH), $numerator, self::WORKED_OUT_WITH) === 0 ? self::plain($answer) : null;
    }
}
