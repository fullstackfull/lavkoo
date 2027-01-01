<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\EntrustedParcel;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Support\ProviderConfig;

/** One service of one company: how a parcel is written for it, asked for, looked for, followed and taken back. Everything around these is the same for all. */
interface CompanyDesk
{
    /** What this service could not take of this parcel, as the key of a reason; null where nothing stands against it. Judged from what is kept here: nothing is sent. */
    public function refusal(ProviderFulfillment $shipment, EntrustedParcel $parcel, Order $order, ProviderConfig $account): ?string;

    /** @return list<string> what a person may say of a parcel to this service, by the names of {@see EntrustedPlanner} */
    public function wishesOf(ProviderConfig $account): array;

    /** @return array<string, mixed> */
    public function bodyOf(ProviderFulfillment $shipment, EntrustedParcel $parcel, Order $order, ProviderConfig $account): array;

    /** @param array<string, mixed> $body */
    public function book(ProviderFulfillment $shipment, array $body, ProviderConfig $account): CompanyAnswer;

    /** What the answer to `book` names; null where it was accepted and names nothing that could be followed. */
    public function bookedAs(CompanyAnswer $answer): ?ParcelFacts;

    /** Whether a refusal only says that the number was used before, which is how a lost answer comes to light. */
    public function saysItIsThereAlready(CompanyAnswer $answer): bool;

    /** Whether its orders are asked for by the number the shop gave them, and not by one of the company's own. */
    public function knowsOurNumber(): bool;

    public function look(EntrustedParcel $parcel, ProviderConfig $account): Sighting;

    /** The key of the reason why this cannot be cancelled from here; null where it can be asked. */
    public function cannotCancel(EntrustedParcel $parcel): ?string;

    public function cancel(EntrustedParcel $parcel, ProviderConfig $account): CompanyAnswer;

    public function statusOf(string $word): ?FulfillmentStatus;
}
