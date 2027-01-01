<?php

namespace App\Services\Odoo\Documents\Dues;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\PolicyBook;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Choices\OpenChoices;
use App\Services\Odoo\Documents\Data\Due;
use App\Services\Odoo\Documents\DocumentStep;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;
use App\Services\Odoo\Documents\Recording\RecordsDues;
use App\Services\Odoo\Documents\Recording\RecordsMoney;
use App\Services\Odoo\Documents\State\DocumentBook;

/** The commission of a seller as the invoice the shop wrote of it, and the agreed statement of a creator as a bill: each once, in the figures of the paper itself. */
class TellsDues implements TellsOdoo
{
    public const POSTED = 'due.posted';

    /** The word by which a scope says that nothing but the amount itself belongs on the bill of a creator. */
    private const NO_TAX = 'none';

    private const PASSED_ON = 'seller_share';

    public function __construct(
        private readonly DuesOfTheShop $dues,
        private readonly PartnerOfADue $partners,
        private readonly InvoiceSteps $steps,
        private readonly DocumentWrites $writes,
        private readonly DocumentBook $book,
        private readonly LinkBook $links,
        private readonly PolicyBook $policies,
        private readonly ShopOutbox $outbox,
        private readonly DocumentChoices $choices,
        private readonly OpenChoices $openChoices,
    ) {
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Commissions;
    }

    public function hears(): array
    {
        return [RecordsDues::SETTLED, RecordsMoney::ASKED_AGAIN];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        return $this->openChoices->holding(scope: $scope, domain: $this->domain(), event: $event, steps: $this->documentsOf(scope: $scope, event: $event));
    }

    private function documentsOf(OdooScope $scope, ShopEvent $event): iterable
    {
        $due = $this->dues->due(of: $event->of);
        $startsOn = $this->policies->startsOn($scope, OdooDomain::Commissions);
        if ($due === null || $startsOn === null || $due->day < $startsOn || !$this->writes->isOpen(name: $due->create, scope: $scope)) {
            return;
        }

        try {
            $there = $this->standing(scope: $scope, of: $due->of);
            if ($there === null) {
                if (!$due->stands) {
                    return;
                }
                yield $this->draftOf(scope: $scope, due: $this->asTheSellerSells(scope: $scope, due: $due));
                $there = $this->standing(scope: $scope, of: $due->of);
            }
            if ($there === null) {
                return;
            }
            $document = $this->book->saw(scope: $scope, kind: $due->kind, of: $due->of, there: $there, told: $due->total());
            if (!$due->stands) {
                throw new DocumentWaits(reason: DocumentWaits::TAKEN_BACK_HERE);
            }
        } catch (DocumentWaits $because) {
            $this->book->waits(scope: $scope, kind: $due->kind, of: $due->of, because: $because);

            return;
        }
        if ($document->state !== DocumentState::Draft || !$this->writes->isOpen(name: $due->post, scope: $scope)) {
            return;
        }

        yield $this->steps->post(name: $due->post, domain: OdooDomain::Commissions, scope: $scope, of: $due->of, draft: $there, total: $due->total(), currency: $due->currency);

        $posted = $this->standing(scope: $scope, of: $due->of);
        if ($posted !== null && $this->book->saw(scope: $scope, kind: $due->kind, of: $due->of, there: $posted, told: $due->total())->state === DocumentState::Posted) {
            $this->outbox->record(new ShopEvent(
                domain: OdooDomain::Payments, name: self::POSTED, of: $due->of, storefrontCountry: $event->storefrontCountry, legalEntityId: $event->legalEntityId, channel: $event->channel,
            ));
        }
    }

    /** The goods of a seller are a cost of the company that sells them, or money it took for the seller. Each has a journal, a product and a tax of its own. */
    private function asTheSellerSells(OdooScope $scope, Due $due): Due
    {
        if ($due->kind !== DocumentKind::SellerEarning) {
            return $due;
        }
        $isAnAgent = $this->choices->ofSeller(scope: $scope, sellerId: (int) $due->partner->id) === DocumentChoices::AGENT;

        return $isAnAgent ? $due->under(setting: self::PASSED_ON) : $due;
    }

    private function standing(OdooScope $scope, LocalRef $of): ?RemoteRecord
    {
        $tied = $this->links->remoteOf($scope, $of, InvoiceSteps::MODEL);

        return $tied === null ? null : $this->steps->read(scope: $scope, document: $tied);
    }

    private function draftOf(OdooScope $scope, Due $due): DocumentStep
    {
        $product = (int) $this->policies->setting($scope, OdooDomain::Commissions, "{$due->setting}_product");

        return $this->steps->draft(
            name: $due->create,
            domain: OdooDomain::Commissions,
            scope: $scope,
            of: $due->of,
            type: $due->moveType,
            total: $due->total(),
            currency: $due->currency,
            values: [
                'partner_id' => $this->partners->of(scope: $scope, partner: $due->partner, legalEntityId: $due->legalEntityId),
                'journal_id' => $this->steps->journal(scope: $scope, domain: OdooDomain::Commissions, setting: "{$due->setting}_journal"),
                'invoice_date' => $due->day,
                'invoice_origin' => $due->text,
                'invoice_line_ids' => [[0, 0, [
                    'product_id' => $product > 0 ? $product : throw new DocumentWaits(reason: DocumentWaits::SERVICE_PRODUCT_NOT_SET, about: $due->setting),
                    'name' => $due->text,
                    'quantity' => 1,
                    'price_unit' => (string) $due->net,
                    'tax_ids' => [[6, 0, $this->taxesOf(scope: $scope, due: $due)]],
                ]]],
            ] + ($due->number === null ? [] : ['payment_reference' => $due->number]),
        );
    }

    /**
     * The taxes of Odoo that say what the paper says. Neither a seller nor a creator is taken to be registered, or not to be: until a person decided, the document waits.
     *
     * @return list<int>
     */
    private function taxesOf(OdooScope $scope, Due $due): array
    {
        // What is only passed on to a seller is no purchase of the company.
        if ($due->setting === self::PASSED_ON) {
            return [];
        }
        $set = $this->policies->setting($scope, OdooDomain::Commissions, "{$due->setting}_taxes");
        if ($set === self::NO_TAX && $due->tax->isZero()) {
            return [];
        }

        return is_array($set) && $set !== [] ? array_map(intval(...), array_values($set)) : throw new DocumentWaits(reason: DocumentWaits::TAX_NOT_DECIDED, about: $due->setting);
    }
}
