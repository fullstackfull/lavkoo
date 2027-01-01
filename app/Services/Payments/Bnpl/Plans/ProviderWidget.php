<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\WidgetMount;

/**
 * The public inputs of a provider's own widget, written as the provider's page names them. Everything in here may be seen by anybody: a public key, a
 * merchant code, a price. `script` is always an address of the connector and never one somebody typed in.
 *
 * `configName` and `config` are a global the script reads before it starts; empty where it reads none. `learnMore` is the provider's own page of the plan
 * for the same inputs, for an app or a page that cannot load the script; null where the provider documents none.
 */
final readonly class ProviderWidget
{
    /**
     * @param string|null $name the class or the tag, null for {@see WidgetMount::SCRIPT}
     * @param array<string, string|bool> $inputs
     * @param array<string, string> $config
     */
    public function __construct(
        public string $gateway,
        public WidgetMount $mount,
        public string $script,
        public ?string $name,
        public array $inputs,
        public ?string $configName = null,
        public array $config = [],
        public ?string $learnMore = null,
    ) {
    }
}
