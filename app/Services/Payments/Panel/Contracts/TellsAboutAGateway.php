<?php

namespace App\Services\Payments\Panel\Contracts;

use App\Services\Payments\Panel\Data\GatewayNews;

/** What another part knows of a gateway for the list and the review. Tag `payments.panel.news`; a part says only what it keeps and leaves the rest null. */
interface TellsAboutAGateway
{
    /** @param list<string>|null $markets the markets the reader may see, null for all of them */
    public function newsOf(string $gateway, ?array $markets): GatewayNews;
}
