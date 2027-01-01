<?php

namespace App\Services\Fulfillment\Decision\Data;

/** A road the public terms of a branch name. It is the first of three facts and opens nothing by itself. */
final readonly class DocumentedRoad
{
    /** @param bool|null $cash whether the terms say that cash is collected on it; null where they do not say */
    public function __construct(
        public string $branch,
        public string $from,
        public string $to,
        public Evidence $evidence,
        public ?string $service = null,
        public ?bool $cash = null,
        public ?string $conditionKey = null,
    ) {
    }
}
