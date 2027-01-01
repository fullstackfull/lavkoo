<?php

namespace App\Services\Fulfillment\Contracts;

use App\Services\Fulfillment\Depots\DeskDidNotAnswer;
use App\Services\Fulfillment\Support\ProviderConfig;
use Carbon\CarbonInterface;

/** A shipping company that lists what it charged, gave back, collected and paid over. Only read: nothing here buys credit or draws money. */
interface TellsItsMoney
{
    /**
     * @return array{lines: list<array<string, mixed>>, is_last: bool} the columns of `carrier_money_lines` a list can fill
     *
     * @throws DeskDidNotAnswer
     */
    public function wallet(ProviderConfig $account, CarbonInterface $from, CarbonInterface $until, int $page): array;

    /**
     * @return array{lines: list<array<string, mixed>>, is_last: bool}
     *
     * @throws DeskDidNotAnswer
     */
    public function shipments(ProviderConfig $account, CarbonInterface $from, CarbonInterface $until, int $page): array;

    /**
     * @return array{lines: list<array<string, mixed>>, is_last: bool} the columns of `carrier_cash_movements`
     *
     * @throws DeskDidNotAnswer
     */
    public function cash(ProviderConfig $account, CarbonInterface $from, CarbonInterface $until, int $page): array;

    /**
     * What its price list makes of one order under a contract of the shop's own. Never what a carrier billed.
     *
     * @return list<array<string, mixed>>
     *
     * @throws DeskDidNotAnswer
     */
    public function expected(ProviderConfig $account, string $order): array;
}
