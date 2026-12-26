<?php

namespace Lavkoo\Validation;

/**
 * One function of the platform, as the inventory writes it down.
 *
 * The id is made from the kind and the key alone, so it stays the same when a function is renamed, moved in a file or listed in another
 * order, and changes only when it becomes another function (another address, another setting).
 */
final class Feature
{
    public const EACH_MARKET = 'each';

    public const PLATFORM = 'platform';

    /** kind => [prefix of the id, what is tried, what is expected]. */
    public const KINDS = [
        'route' => ['RT', 'The address is asked for by its role, and by one who may not', 'It answers its role, and refuses the other'],
        'menu' => ['MN', 'The entry is chosen in the rendered menu', 'It is shown to its role alone and opens its page'],
        'screen' => ['SC', 'Opened empty, with ordinary data and with much of it', 'It is drawn whole, without an error of a script'],
        'form' => ['FM', 'Sent with good values, with bad ones and by one who may not', 'Good values are stored and take effect; the others are refused with a reason'],
        'filter' => ['FL', 'Every field of it is used, alone and together', 'The list holds what was asked for, and its export agrees'],
        'tab' => ['TB', 'The tab is chosen, and the page reloaded', 'It shows its own part'],
        'button' => ['BT', 'The control is used', 'It does what its label says'],
        'export' => ['EX', 'The file is asked for with and without data', 'A file that opens, with the rows of the screen'],
        'setting' => ['ST', 'The value is changed, saved and read again', 'The behaviour it names changes, and nothing else does'],
        'policy' => ['PL', 'The rule is changed inside and outside its bounds', 'It is kept inside them and the platform follows it'],
        'switch' => ['SW', 'The switch is turned on and back in a test installation', 'The behaviour it names begins and ends with it'],
        'component' => ['TC', 'Added in Theme Studio, filled, published', 'The website and the app draw it as the preview did'],
        'component-setting' => ['TS', 'The setting is given each kind of value', 'The section changes accordingly on each device and palette'],
        'look-setting' => ['TL', 'The value of the look is changed and published', 'Every page wears it, in the website and in the app'],
        'starter' => ['TT', 'The ready-made theme is installed in a draft', 'A whole theme that can be published'],
        'theme-page' => ['TP', 'The page is arranged and opened', 'It shows what was arranged'],
        'schedule' => ['CR', 'The task is run by the clock', 'It does its work once and says so'],
        'job' => ['JB', 'The job is queued, fails, and is tried again', 'It ends once, whatever happened between'],
        'command' => ['CM', 'The command is run with and without its options', 'It says what it did and refuses what is not safe'],
        'event' => ['EV', 'What raises the event is done', 'Each listener does its work once'],
        'mail' => ['ML', 'What sends the message is done, in each language', 'The right person receives the right words'],
        'notification' => ['NT', 'What sends the message is done', 'It arrives once, in the language and market of its reader'],
        'integration' => ['IN', 'Connected with a test account of the provider', 'Connection, success, refusal, timeout and repetition are handled'],
        'module' => ['MD', 'The module is used from its menu to its result', 'Every part of it works together'],
        'permission' => ['PM', 'Given to a role, and taken away', 'The role can do this and nothing more'],
        'capability' => ['CP', 'Used from the phone with and without the grant', 'It works in the granted markets and is refused elsewhere'],
        'app-route' => ['AR', 'Opened from inside the app and from a link', 'The right screen with its data'],
        'app-screen' => ['AS', 'Opened with data, without, offline, and in both directions', 'It is drawn whole and can be left'],
        'app-call' => ['AC', 'The app asks the server for it', 'The server knows the address and the app reads the answer'],
        'requirement' => ['RQ', 'Its acceptance criteria are tried on the running platform', 'Each criterion holds'],
    ];

    /**
     * @param array<string, mixed> $facts market, role, permission, needs, untestable, and whatever else describes this kind
     * @return array<string, mixed>
     */
    public static function of(string $kind, string $surface, string $key, string $name, string $source, array $facts = []): array
    {
        return array_filter([
            'id' => self::id($kind, $key),
            'kind' => $kind,
            'surface' => $surface,
            'name' => mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', $name)), 0, 120, '…'),
            'key' => $key,
            'source' => $source,
            'market' => $facts['market'] ?? self::EACH_MARKET,
            'role' => $facts['role'] ?? '',
        ] + $facts, static fn (mixed $value): bool => $value !== '' && $value !== [] && $value !== null);
    }

    public static function id(string $kind, string $key): string
    {
        return self::KINDS[$kind][0] . '-' . substr(sha1($kind . '|' . $key), 0, 10);
    }

    /** `order_pending_message` and `Payments_&_Tax` as a person reads them. */
    public static function words(string $text): string
    {
        return ucfirst(trim((string) preg_replace('/[_\s]+/', ' ', $text)));
    }
}
