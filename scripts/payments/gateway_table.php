<?php

/**
 * The table of docs/payments/gateways.md: which gateway of which shop can do what, read from the files of each shop and never from the names of its lists.
 * An ability stands in the table only where the file scripts/payments/gateway_proofs.php names holds the text that proves it, in that very checkout.
 *
 *   php scripts/payments/gateway_table.php [--shop=<name>=<checkout>]... [--write | --check]
 *
 * Without a shop it reads this checkout alone. `--write` puts the table between the two marks of the page, `--check` answers 1 where the page says something
 * else of THIS checkout, so it can be asked without the others at hand.
 */
const PAGE = __DIR__ . '/../../docs/payments/gateways.md';
const FROM = '<!-- table: php scripts/payments/gateway_table.php -->';
const TO = '<!-- end of the table -->';
const ABILITIES = [
    'start' => 'starts', 'read_state' => 'asked', 'find_by_our_reference' => 'found by our reference', 'notification' => 'writes to us', 'capture' => 'captures',
    'cancel' => 'cancels', 'refund' => 'gives back', 'partial_refund' => 'a part of it', 'read_refund' => 'refund asked', 'check_without_writing' => 'connection tested',
    'several_accounts' => 'accounts of companies',
];
const BY_HAND = ['cash_on_delivery' => 'manual', 'offline_payment' => 'manual', 'pay_by_wallet' => 'internal'];

$proofs = require __DIR__ . '/gateway_proofs.php';

/** @return array<string, array{standing: string, can: list<string>, lists: list<string>}> */
$read = static function (string $checkout) use ($proofs): array {
    $text = static fn (string $file): string => is_file("$checkout/$file") ? (string) file_get_contents("$checkout/$file") : '';
    $part = static fn (string $source, string $expression): string => preg_match($expression, $source, $found) === 1 ? $found[1] : '';
    $keys = static function (string $source, string $expression): array {
        preg_match_all($expression, $source, $found);

        return array_values(array_unique($found[1]));
    };
    $catalog = $text('app/Services/Payments/PaymentGatewayCatalog.php');
    $aliases = $keys($part($catalog, '~const ALIASES = \[(.*?)\];~s'), "~'(\w+)' =>~");
    $mayHaveAccounts = $keys($part($text('config/gcc.php'), "~'payment_accounts' => \[.*?'gateways' => \[(.*?)\]~s"), "~'(\w+)'~");
    $lists = [
        'start address' => array_diff($keys($catalog, "~^\s*'(\w+)' => 'payment/~m"), $aliases),
        'offered by default' => $keys($part($text('app/Utils/Helpers.php'), '~function getDefaultPaymentGateways.*?\{(.*?)\n    \}~s'), "~'(\w+)'~")
            ?: $keys($part($text('app/Enums/GlobalConstant.php'), '~const DEFAULT_PAYMENT_GATEWAYS\s*=\s*\[(.*?)\]~s'), "~'(\w+)'~"),
        'form in the panel' => $keys($part($text('app/Library/Constant.php'), '~const GATEWAYS_PAYMENT_METHODS = \[(.*?)\n\];~s'), "~'key' => '(\w+)'~"),
        'currencies written down' => $keys($text('app/Traits/PaymentGatewayTrait.php'), '~^ {12}"(\w+)" => \[~m'),
        'accounts' => $mayHaveAccounts,
    ];

    $rows = $connectors = [];
    foreach (glob("$checkout/app/Services/Payments/{*,*/*}/*Connector.php", GLOB_BRACE) as $file) {
        $source = (string) file_get_contents($file);
        // What a connector says it can do is the list the engine lets it be asked by, so the list itself is the proof.
        $key = $part($source, "~const (?:string )?KEY = '(\\w+)'~");
        $declared = $part($source, '~capabilities: \[(.*?)\]~s');
        if ($key !== '' && $declared !== '') {
            $connectors[$key] = array_values(array_filter(array_keys(ABILITIES), static fn (string $ability): bool => preg_match('~PaymentCapability::' . strtoupper($ability) . '\b~', $declared) === 1));
        }
    }
    foreach (array_unique([...array_merge(...array_values(array_map(array_values(...), $lists))), ...array_merge(...array_map(array_keys(...), array_values($proofs)))]) as $gateway) {
        $can = [];
        foreach (array_keys(ABILITIES) as $ability) {
            $proof = $proofs[$ability][$gateway] ?? null;
            $isProved = $proof !== null && preg_match($proof[1], $text($proof[0])) === 1;
            if ($isProved && ($ability !== 'several_accounts' || in_array($gateway, $mayHaveAccounts, true))) {
                $can[] = $ability;
            }
        }
        if (isset($connectors[$gateway]) && $can === []) {
            continue;
        }
        $rows[$gateway] = [
            'standing' => match (true) {
                in_array('start', $can, true) => 'connected',
                in_array($gateway, $lists['start address'], true) => 'addon',
                default => 'name_only',
            },
            'can' => $can,
            'lists' => array_keys(array_filter($lists, static fn (array $list): bool => in_array($gateway, $list, true))),
        ];
    }
    uksort($rows, static fn (string $one, string $other): int => [array_search($rows[$one]['standing'], ['connected', 'addon', 'name_only'], true), $one]
        <=> [array_search($rows[$other]['standing'], ['connected', 'addon', 'name_only'], true), $other]);
    ksort($connectors);
    foreach ($connectors as $gateway => $can) {
        $rows["$gateway, connector"] = ['standing' => 'connected', 'can' => $can, 'lists' => ['the engine']];
    }

    return $rows;
};

$shops = [];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('~^--shop=([^=]+)=(.+)$~', $argument, $named) === 1) {
        if (!is_file("$named[2]/artisan")) {
            fwrite(STDERR, "No shop at $named[2]\n");
            exit(2);
        }
        $shops[$named[1]] = $read(rtrim($named[2], '/'));
    }
}
$here = $read(dirname(__DIR__, 2));
$shops = $shops === [] ? ['this checkout' => $here] : $shops;

$rowsOf = static function (array $rows): array {
    $lines = [];
    foreach ($rows as $gateway => $row) {
        $lines[] = '| `' . $gateway . '` | ' . $row['standing'] . ' | '
            . implode(' | ', array_map(static fn (string $ability): string => in_array($ability, $row['can'], true) ? 'yes' : '', array_keys(ABILITIES)))
            . ' | ' . implode(', ', $row['lists']) . ' |';
    }
    foreach (BY_HAND as $way => $standing) {
        $lines[] = "| `$way` | $standing |" . str_repeat('  |', count(ABILITIES) + 1);
    }

    return $lines;
};

if (in_array('--check', $argv, true)) {
    $page = (string) file_get_contents(PAGE);
    $missing = array_filter($rowsOf($here), static fn (string $line): bool => !str_contains($page, $line));
    echo $missing === [] ? "The page says what the files say.\n" : "The page does not say:\n" . implode("\n", $missing) . "\n";
    exit($missing === [] ? 0 : 1);
}

$alike = [];
foreach ($shops as $name => $rows) {
    $alike[implode("\n", $rowsOf($rows))][] = $name;
}
$table = '';
foreach ($alike as $lines => $names) {
    $table .= "\n**" . implode(', ', $names) . "**\n\n| Gateway | Standing | " . implode(' | ', ABILITIES) . " | Named in |\n|" . str_repeat('---|', count(ABILITIES) + 3) . "\n$lines\n";
}
if (!in_array('--write', $argv, true)) {
    echo $table;
    exit(0);
}
$page = (string) file_get_contents(PAGE);
[$before, $rest] = explode(FROM, $page, 2);
file_put_contents(PAGE, $before . FROM . "\n" . $table . "\n" . TO . explode(TO, $rest, 2)[1]);
echo "Written.\n";
