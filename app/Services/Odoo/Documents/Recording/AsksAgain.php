<?php

namespace App\Services\Odoo\Documents\Recording;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDocument;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Documents\Dues\DuesOfTheShop;
use App\Services\Odoo\Engine\Installation;
use Illuminate\Support\Str;

/** Looks at a document once more: when a person asks for it, and by itself once a day for what waits, since what it waited for may have been set by then. */
class AsksAgain
{
    private const AT_ONCE = 200;

    public function __construct(
        private readonly Installation $installation,
        private readonly RecordsMoney $money,
        private readonly DuesOfTheShop $dues,
        private readonly ShopOutbox $outbox,
    ) {
    }

    public function about(OdooDocument $document): void
    {
        $this->ask(document: $document, version: (string) Str::ulid());
    }

    public function aboutWhatWaits(): void
    {
        if (!$this->installation->isOn()) {
            return;
        }
        OdooDocument::query()->whereIn('state', [DocumentState::Waiting, DocumentState::Draft])->where('kind', '!=', DocumentKind::TillTicket)
            ->lazyById(self::AT_ONCE)->each(fn (OdooDocument $document) => $this->ask(document: $document, version: now()->toDateString()));
    }

    private function ask(OdooDocument $document, string $version): void
    {
        if ($document->order_id !== null) {
            $this->money->askAgain(orderId: $document->order_id, version: $version);

            return;
        }
        $this->outbox->record(new ShopEvent(
            domain: OdooDomain::Invoicing,
            name: RecordsMoney::ASKED_AGAIN,
            of: new LocalRef(type: $document->ref_type, id: $document->ref_id, version: $version),
            storefrontCountry: $document->storefront_country ?: $this->dues->countryOf($document->legal_entity_id),
            legalEntityId: $document->legal_entity_id,
        ));
    }
}
