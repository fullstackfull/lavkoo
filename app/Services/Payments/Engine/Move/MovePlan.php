<?php

namespace App\Services\Payments\Engine\Move;

use SensitiveParameter;

/**
 * What moving one gateway in one market would do. With a problem in it nothing is done, and the gateway goes on as it was. It names the keys that are carried
 * over and hands their values to the one who writes them, never to a page.
 */
final readonly class MovePlan
{
    public const FROM_AN_ACCOUNT = 'account';

    public const FROM_THE_SHARED_SETTINGS = 'shared_settings';

    /** It is not offered there today, so there is nothing to carry over and the market only begins to be governed. */
    public const FROM_NOTHING = 'nothing';

    /**
     * @param int|null $accountId the account that would serve the market, null where one would be made
     * @param list<string> $channels
     * @param list<string> $methods
     * @param list<string> $problems keys for translate()
     * @param array<string, string> $secrets
     */
    public function __construct(
        public string $gateway,
        public string $market,
        public string $from,
        public string $environment,
        public ?string $currency = null,
        public ?int $company = null,
        public ?int $owner = null,
        public ?int $accountId = null,
        public ?string $region = null,
        public ?string $merchant = null,
        public array $channels = [],
        public array $methods = [],
        public array $problems = [],
        public bool $isMoved = false,
        #[SensitiveParameter] private array $secrets = [],
    ) {
    }

    /** @return list<string> */
    public function namesOfTheKeys(): array
    {
        return array_keys($this->secrets);
    }

    /** @return array<string, string> */
    public function secrets(): array
    {
        return $this->secrets;
    }

    /** @return array<string, mixed> without a key */
    public function __debugInfo(): array
    {
        return array_diff_key(get_object_vars($this), ['secrets' => true]);
    }

    public function __serialize(): array
    {
        return $this->__debugInfo();
    }
}
