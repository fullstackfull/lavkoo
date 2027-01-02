<?php

namespace App\Services\Payments\PayPlans;

use App\Services\Payments\PayPlans\Data\PlansShown;

/** The pieces the part under a price puts in its place, drawn by the server: on the website and in the preview of the panel alike. */
final readonly class PlansDrawn
{
    public const NOTHING = ['order' => [], 'waiting' => [], 'providers' => []];

    public function __construct(private PlansInWords $words)
    {
    }

    /** @return array<string, mixed> */
    public function of(?PlansShown $shown): array
    {
        if ($shown === null || $shown->isEmpty()) {
            return self::NOTHING;
        }

        $said = $this->words->of(shown: $shown, withTheSign: true);
        $said['providers'] = array_map(static fn (array $one): array => [
            'key' => $one['key'],
            'promises' => array_column($one['plans'], 'promise'),
            'widget' => $one['widget'],
            'tab' => view('web-views.partials.pay-plans._tab', ['one' => $one])->render(),
            'plan' => view('web-views.partials.pay-plans._plan', ['one' => $one])->render(),
            'row' => view('web-views.partials.pay-plans._row', ['one' => $one])->render(),
        ], $said['providers']);

        return $said;
    }
}
