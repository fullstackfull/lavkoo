<?php

namespace App\Services\Fulfillment\Providers\Direct;

/** The register of what a company's documentation says, as data: a page, a check or the connector contract of the deciding part can read it. */
interface DescribesItsDocuments
{
    /** @return list<DocumentedAbility> */
    public static function abilities(): array;
}
