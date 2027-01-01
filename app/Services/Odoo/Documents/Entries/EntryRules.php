<?php

namespace App\Services\Odoo\Documents\Entries;

use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;

/** From which account to which each amount moves, by what the owner chose. */
class EntryRules
{
    /** @var array<string, array{0: string, 1: string}> the write that makes an entry of each kind and the one that posts it */
    private const WRITES = [
        EntriesOfTheShop::RIDER_CASH => [DocumentWrites::CREATE_RIDER_CASH, DocumentWrites::POST_RIDER_CASH],
        EntriesOfTheShop::RIDER_CHARGE => [DocumentWrites::CREATE_RIDER_EARNING, DocumentWrites::POST_RIDER_EARNING],
        EntriesOfTheShop::RIDER_PAYOUT => [DocumentWrites::CREATE_RIDER_EARNING, DocumentWrites::POST_RIDER_EARNING],
        EntriesOfTheShop::GIFT => [DocumentWrites::CREATE_GIFT, DocumentWrites::POST_GIFT],
        EntriesOfTheShop::POINTS => [DocumentWrites::CREATE_POINTS, DocumentWrites::POST_POINTS],
        EntriesOfTheShop::POINTS_TAKEN_BACK => [DocumentWrites::CREATE_POINTS, DocumentWrites::POST_POINTS],
        EntriesOfTheShop::POINTS_TURNED => [DocumentWrites::CREATE_POINTS, DocumentWrites::POST_POINTS],
    ];

    public function __construct(private readonly DocumentChoices $choices)
    {
    }

    /** @return array{0: string, 1: string}|null null where it is no entry at all */
    public function writesOf(string $type): ?array
    {
        return self::WRITES[$type] ?? null;
    }

    /**
     * The account that is debited and the one that is credited, by name. Null where the choice means that it is not told.
     *
     * @return array{0: string, 1: string}|null
     */
    public function accountsOf(OdooScope $scope, string $type): ?array
    {
        $chose = fn (string $question): string => $this->choices->of(scope: $scope, question: $question);

        return match ($type) {
            EntriesOfTheShop::RIDER_CASH => [Accounts::CASH_BOX, Accounts::RIDER_CASH],
            // A wage is booked with the other wages, and what a rider is paid then is a part of it.
            EntriesOfTheShop::RIDER_CHARGE => $chose(DocumentChoices::RIDERS) === DocumentChoices::SERVICE ? [Accounts::RIDER_COST, Accounts::OWED_TO_RIDERS] : null,
            EntriesOfTheShop::RIDER_PAYOUT => $chose(DocumentChoices::RIDERS) === DocumentChoices::SERVICE ? [Accounts::OWED_TO_RIDERS, Accounts::RIDER_BANK] : null,
            EntriesOfTheShop::GIFT => [$chose(DocumentChoices::GIFTS) === DocumentChoices::MARKETING ? Accounts::MARKETING_COST : Accounts::DISCOUNTS_GIVEN, Accounts::WALLETS],
            EntriesOfTheShop::POINTS => $chose(DocumentChoices::POINTS) === DocumentChoices::WHEN_EARNED ? [Accounts::DISCOUNTS_GIVEN, Accounts::POINTS_OWED] : null,
            EntriesOfTheShop::POINTS_TAKEN_BACK => $chose(DocumentChoices::POINTS) === DocumentChoices::WHEN_EARNED ? [Accounts::POINTS_OWED, Accounts::DISCOUNTS_GIVEN] : null,
            EntriesOfTheShop::POINTS_TURNED => [$chose(DocumentChoices::POINTS) === DocumentChoices::WHEN_EARNED ? Accounts::POINTS_OWED : Accounts::DISCOUNTS_GIVEN, Accounts::WALLETS],
            default => throw new DocumentWaits(reason: DocumentWaits::CHOICE_NOT_MADE, about: $type),
        };
    }
}
