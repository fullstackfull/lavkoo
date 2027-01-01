<x-k.facts :items="[
    [translate('countries_an_order_may_go_to'), sideBySide(array_map(static fn (string $code): string => $named[$code] ?? $code, $ability->orderCountries))],
    [translate('currencies'), sideBySide(array_keys($ability->currencies))],
    [translate('channel'), sideBySide(array_map(static fn (string $one): string => \App\Services\Payments\Panel\WordsOfPaying::channel($one), $ability->channels))],
    [translate('financing_products_in_the_contract'), sideBySide($ability->products)],
    [translate('version_of_its_interface'), $ability->protocol],
    [translate('where_the_provider_says_so'), $ability->source],
    [translate('on_which_day_you_read_it'), $ability->provedOn ?? translate('nobody_yet')],
]" />
