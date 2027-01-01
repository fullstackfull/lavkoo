<?php

namespace App\Services\Fulfillment\Decision\Contracts;

use App\Services\Fulfillment\Decision\Data\ConnectorDescription;

/**
 * What a connector can do, and who says so. Named in `config/fulfillment.php` under `connector`, and read by the page of the accounts, by the roads and by
 * the decision.
 *
 * It calls nobody and reads no account: it says what the company's own documents say, each with where and when it was read, and what is missing where they
 * say nothing. What is not written there is written as missing and is never guessed. A description opens nothing.
 */
interface DescribesAConnector
{
    public function describe(): ConnectorDescription;
}
