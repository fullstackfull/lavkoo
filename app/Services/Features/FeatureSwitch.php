<?php

namespace App\Services\Features;

use App\Services\Platform\Policy;
use Closure;

/** Where the switch of a feature lives and how it stands. It is read from there every time, so the page never says anything the shop does not do. */
final readonly class FeatureSwitch
{
    public const ON_IN_THE_PANEL = 'switched_on_in_the_panel';

    public const OFF_IN_THE_PANEL = 'switched_off_in_the_panel';

    public const NEVER_SWITCHED_ON = 'nobody_has_switched_it_on_yet';

    public const ON_ON_THE_SERVER = 'the_file_of_the_server_has_it_on';

    public const OFF_ON_THE_SERVER = 'the_file_of_the_server_has_it_off';

    public const SHIPS_ON = 'this_shop_came_with_it_switched_on';

    public const ALWAYS_ON = 'it_is_always_on';

    /**
     * @param Closure(): array{0: bool, 1: string} $reads whether it is on, and why
     * @param string|null $variable the line of the server's file, for the technician
     * @param string|null $setting the setting of the shop the panel writes
     * @param string|null $policy the operating rule the panel writes
     */
    private function __construct(private Closure $reads, public ?string $variable = null, public ?string $setting = null, public ?string $policy = null)
    {
    }

    /** A setting of the shop that is 1 or 0. */
    public static function setting(string $name): self
    {
        return new self(reads: static fn (): array => self::saidInThePanel(getWebConfig(name: $name)), setting: $name);
    }

    /** A setting of the shop that is 1 or 0, and until somebody decided it, what the profile of the shop says. */
    public static function shipped(string $name): self
    {
        return new self(reads: static function () use ($name): array {
            $answer = getWebConfig(name: $name);

            return ($answer === null || $answer === '') && ShippedFeatures::untilTheOwnerDecides($name) ? [true, self::SHIPS_ON] : self::saidInThePanel($answer);
        }, setting: $name);
    }

    /** A setting of the shop that keeps its switch as `status` beside its other answers. */
    public static function statusIn(string $name): self
    {
        return new self(reads: static fn (): array => self::saidInThePanel(((array) getWebConfig(name: $name))['status'] ?? null));
    }

    /** A line of the server's file, which the panel reads and never writes. */
    public static function server(string $config, string $variable, mixed $on = true): self
    {
        return new self(reads: static fn (): array => self::saidOnTheServer($on === true ? (bool) config($config) : config($config) === $on), variable: $variable);
    }

    /** An operating rule: what the panel decided, and until it has, the server's file. */
    public static function policy(string $key, string $variable): self
    {
        return new self(reads: static function () use ($key): array {
            $policy = app(Policy::class);

            return $policy->isSet($key) ? self::saidInThePanel($policy->get($key)) : self::saidOnTheServer((bool) $policy->get($key));
        }, variable: $variable, policy: $key);
    }

    /** A switch with a page and a way of its own. @param Closure(): array{0: bool, 1: string} $reads */
    public static function asked(Closure $reads, ?string $variable = null): self
    {
        return new self(reads: $reads, variable: $variable);
    }

    /** Something that works as soon as what it needs is there. */
    public static function none(): self
    {
        return new self(reads: static fn (): array => [true, self::ALWAYS_ON]);
    }

    /** @return array{0: bool, 1: string} */
    public function stands(): array
    {
        return ($this->reads)();
    }

    /** @return array{0: bool, 1: string} */
    public static function saidInThePanel(mixed $answer): array
    {
        return match (true) {
            $answer === null || $answer === '' => [false, self::NEVER_SWITCHED_ON],
            filter_var($answer, FILTER_VALIDATE_BOOLEAN) => [true, self::ON_IN_THE_PANEL],
            default => [false, self::OFF_IN_THE_PANEL],
        };
    }

    /** @return array{0: bool, 1: string} */
    public static function saidOnTheServer(bool $isOn): array
    {
        return [$isOn, $isOn ? self::ON_ON_THE_SERVER : self::OFF_ON_THE_SERVER];
    }
}
