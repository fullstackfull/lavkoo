<?php

namespace App\Services\Payments\Bnpl\Providers;

use App\Services\Fulfillment\Support\PiiRedactor;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use App\Services\Payments\GatewayAnswer;

/** What a pay-later provider answered when it was told to do something: that it did, or that it will not (D2-09). */
final readonly class ProviderReply
{
    private const LONGEST_SENTENCE = 255;

    public function __construct(
        public bool $isRefused,
        public GatewayAnswer $says,
        private int $status,
    ) {
    }

    /**
     * The provider's no, as it is written down on the row it answers. Its sentence may repeat what it was sent, so whatever would lead to a
     * person is taken out of it before anybody stores it.
     *
     * @param string $code the field this provider writes the code of a refusal in
     * @param string $sentence the field it writes the reason in
     */
    public function refusal(string $code, string $sentence): BnplProviderOutcome
    {
        return BnplProviderOutcome::failed(
            code: $this->says->text($code) ?: "refused_with_{$this->status}",
            message: PiiRedactor::scrubToFit($this->says->text($sentence) ?: "The provider answered {$this->status} and gave no reason.", self::LONGEST_SENTENCE),
        );
    }
}
