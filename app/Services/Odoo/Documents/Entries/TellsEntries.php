<?php

namespace App\Services\Odoo\Documents\Entries;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\DayOfAMarket;
use App\Services\Odoo\Documents\DocumentStep;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Dues\DuesOfTheShop;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;
use App\Services\Odoo\Documents\Payments\WritesPaymentsDown;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\State\DocumentBook;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\StorefrontCurrency;

/** Cash a rider hands over, what riders earn, gifts in a wallet and points: each one entry of two lines, between the accounts the owner's choice names. */
class TellsEntries implements TellsOdoo
{
    private const TYPE = 'entry';

    public function __construct(
        private readonly EntriesOfTheShop $entries,
        private readonly EntryRules $rules,
        private readonly DocumentChoices $choices,
        private readonly DuesOfTheShop $dues,
        private readonly WritesPaymentsDown $payments,
        private readonly InvoiceSteps $steps,
        private readonly DocumentWrites $writes,
        private readonly DocumentBook $book,
        private readonly LinkBook $links,
        private readonly StorefrontCurrency $currencies,
        private readonly OpenChoices $openChoices,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Payments;
    }

    public function hears(): array
    {
        return [RecordsEntries::MOVED, RecordsMoney::ASKED_AGAIN];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        return $this->openChoices->holding(scope: $scope, domain: $this->domain(), event: $event, steps: $this->documentsOf(scope: $scope, event: $event));
    }

    private function documentsOf(OdooScope $scope, ShopEvent $event): iterable
    {
        [$create, $post] = $this->rules->writesOf(type: $event->of->type) ?? [null, null];
        if ($create === null || !$this->writes->isOpen(name: $create, scope: $scope)) {
            return;
        }
        $of = new LocalRef(type: $event->of->type, id: $event->of->id);
        $entry = $this->entries->of(of: $of);
        if ($entry === null || !$this->payments->isSince(scope: $scope, day: $day = DayOfAMarket::of(moment: $entry->moment, country: (string) $entry->country))) {
            return;
        }

        try {
            $accounts = $this->rules->accountsOf(scope: $scope, type: $of->type);
            if ($accounts === null) {
                return;
            }
            $this->mustBeOf(scope: $scope, entry: $entry);
            $amount = $this->amountOf(scope: $scope, entry: $entry);
            $there = $this->standing(scope: $scope, of: $of);
            if ($there === null) {
                yield $this->draftOf(scope: $scope, entry: $entry, amount: $amount, accounts: $accounts, day: $day, create: $create);
                $there = $this->standing(scope: $scope, of: $of);
            }
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: DocumentKind::Entry, of: $of, because: $because);

            return;
        }
        if ($there === null) {
            return;
        }
        $state = $this->book->saw(scope: $scope, kind: DocumentKind::Entry, of: $of, there: $there, told: $amount)->state;
        if ($state !== DocumentState::Draft || !$this->writes->isOpen(name: $post, scope: $scope)) {
            return;
        }

        yield $this->steps->post(name: $post, domain: OdooDomain::Payments, scope: $scope, of: $of, draft: $there, total: $amount, currency: $entry->currency);

        $posted = $this->standing(scope: $scope, of: $of);
        if ($posted !== null) {
            $this->book->saw(scope: $scope, kind: DocumentKind::Entry, of: $of, there: $posted, told: $amount);
        }
    }

    private function standing(OdooScope $scope, LocalRef $of): ?RemoteRecord
    {
        $tied = $this->links->remoteOf($scope, $of, InvoiceSteps::MODEL);

        return $tied === null ? null : $this->steps->read(scope: $scope, document: $tied);
    }

    /** @param array{0: string, 1: string} $accounts */
    private function draftOf(OdooScope $scope, ShopEntry $entry, Money $amount, array $accounts, string $day, string $create): DocumentStep
    {
        $currencyId = $this->steps->currency(scope: $scope, code: $entry->currency);
        $line = fn (string $account, Money $moves): array => [0, 0, [
            'account_id' => $this->choices->account(scope: $scope, name: $account), 'name' => $entry->text, 'currency_id' => $currencyId, 'amount_currency' => (string) $moves,
        ]];

        return $this->steps->draft(
            name: $create,
            domain: OdooDomain::Payments,
            scope: $scope,
            of: $entry->of,
            type: self::TYPE,
            total: $amount,
            currency: $entry->currency,
            values: [
                'journal_id' => $this->steps->journal(scope: $scope, domain: OdooDomain::Payments, setting: DocumentChoices::ENTRY_JOURNAL),
                'date' => $day,
                'line_ids' => [$line($accounts[0], $amount), $line($accounts[1], $amount->negated())],
            ],
        );
    }

    private function amountOf(OdooScope $scope, ShopEntry $entry): Money
    {
        if ($entry->currency === null) {
            throw new DocumentWaits(reason: DocumentWaits::CURRENCY_NOT_FROZEN);
        }

        return in_array($entry->of->type, EntriesOfTheShop::COUNTS, true)
            ? $entry->amount->times($this->choices->worthOfAPoint(scope: $scope))->round($this->currencies->decimalsKeptIn($entry->currency))
            : $entry->amount;
    }

    /** A record that names a company is of that company. One of a kind that names none is of the market its money belongs to. */
    private function mustBeOf(OdooScope $scope, ShopEntry $entry): void
    {
        if ($entry->country === null) {
            throw new DocumentWaits(reason: DocumentWaits::MARKET_NOT_KNOWN);
        }
        if ($scope->legalEntityId === null) {
            return;
        }
        if ($entry->namesItsCompany && $entry->legalEntityId === null) {
            throw new DocumentWaits(reason: DocumentWaits::COMPANY_NOT_NAMED);
        }
        $country = $scope->storefrontCountry ?: $this->dues->countryOf($scope->legalEntityId);
        $isOfIt = $entry->namesItsCompany ? $entry->legalEntityId === $scope->legalEntityId : $country === $entry->country;
        if (!$isOfIt) {
            throw new DocumentWaits(reason: DocumentWaits::COMPANY_IS_ANOTHER);
        }
    }
}
