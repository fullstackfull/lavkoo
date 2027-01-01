<?php

namespace App\Services\Odoo\Taxes\Data;

use App\Enums\Odoo\TaxGap;
use App\Enums\Odoo\TaxKind;
use App\Enums\Odoo\TaxTreatment;

/** One tax of one line: how it stands and what it comes to. A tax that is not decided has no amounts, only what is missing. */
final readonly class TaxAnswer
{
    /** @param array<string, mixed>|null $rule the frozen copy of the rule */
    public function __construct(
        public TaxKind $kind,
        public TaxTreatment $treatment,
        public ?TaxGap $gap = null,
        public ?string $gapOf = null,
        public ?int $ruleId = null,
        public ?array $rule = null,
        public ?int $registrationId = null,
        public ?string $net = null,
        public ?string $tax = null,
        public ?string $deductible = null,
        public ?string $notDeductible = null,
    ) {
    }

    /** `fact_missing:goods_class` */
    public function missing(): ?string
    {
        return $this->gap === null ? null : $this->gap->value . ($this->gapOf === null ? '' : ':' . $this->gapOf);
    }
}
