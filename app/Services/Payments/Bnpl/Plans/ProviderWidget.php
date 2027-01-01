<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Enums\Bnpl\WidgetMount;

/**
 * The public inputs of a provider's own widget, written as the provider's page names them. Everything in here may be seen by anybody: a public key, a
 * merchant code, a price. `script` is always an address of the connector and never one somebody typed in.
 *
 * `configName` and `config` are a global the script reads before it starts; empty where it reads none. `learnMore` is the provider's own page of the plan
 * for the same inputs, for an app or a page that cannot load the script; null where the provider documents none.
 *
 * `placeInput` is the input a {@see WidgetMount::CONSTRUCTOR} is told its place by, and `placeIsAnId` whether that is the id of the element or a selector
 * of it. `isModule` and `integrity` belong to the script tag. A number among the inputs has to reach the script as a number.
 */
final readonly class ProviderWidget
{
    /**
     * @param string|null $name the class or the tag, null for {@see WidgetMount::SCRIPT}
     * @param array<string, string|bool|int> $inputs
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
        public string $placeInput = 'selector',
        public bool $placeIsAnId = false,
        public bool $isModule = false,
        public ?string $integrity = null,
    ) {
    }
}
