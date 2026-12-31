<?php

namespace App\Services\Features;

/** How a feature stands at this moment, and every true reason for it, the one that decides first. */
final readonly class FeatureState
{
    public const ON = 'on';

    public const OFF = 'off';

    public const NOT_YET = 'not_yet';

    /**
     * @param list<array{key: string, with: ?string}> $why the words of each reason, and the feature it speaks of
     * @param list<string> $technical what a technician looks for: a line of the server's file, a table, an add-on
     */
    public function __construct(public string $is, public array $why, public array $technical = [])
    {
    }

    public function isOn(): bool
    {
        return $this->is === self::ON;
    }

    /** @return list<string> */
    public function reasons(): array
    {
        return array_map(static fn (array $reason): string => $reason['with'] === null
            ? translate($reason['key'])
            : str_replace(':feature', FeatureRegistry::of($reason['with'])?->name() ?? '', translate($reason['key'])), $this->why);
    }
}
