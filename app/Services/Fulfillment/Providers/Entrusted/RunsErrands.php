<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\EntrustedErrand;
use App\Models\EntrustedParcel;
use App\Models\Order;
use App\Services\Fulfillment\Support\ProviderConfig;

/** A company that goes for a parcel it has brought: to take goods back, to change them, or to collect cash. */
interface RunsErrands
{
    /** @return list<StepOfAParcel> the kinds its documentation describes */
    public function errands(): array;

    /** @return list<string> the reasons it takes, empty where it asks for none */
    public function reasons(StepOfAParcel $kind): array;

    /** The key of the reason why this errand cannot be asked; null where it can. */
    public function cannotRun(StepOfAParcel $kind, EntrustedParcel $parcel): ?string;

    public function run(EntrustedErrand $errand, EntrustedParcel $parcel, Order $order, ProviderConfig $account): CompanyAnswer;

    public function ranAs(CompanyAnswer $answer): ParcelFacts;

    public function lookForErrand(EntrustedErrand $errand, ProviderConfig $account): Sighting;

    public function statusOfErrand(EntrustedErrand $errand, string $word): ?FulfillmentStatus;
}
