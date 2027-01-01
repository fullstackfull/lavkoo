<?php

/**
 * Compares the payment code of two checkouts of the shop by what the files hold, and names every difference. Nothing is written, in either of them.
 *
 *   php scripts/payments/compare_checkouts.php <one checkout> <another> [--same=lavkoo,aura] [--lines]
 *
 * `--same` lists words that mean the same shop in the two: each is read as the first of them, in the names of files and in their text, whatever its case.
 * `--lines` shows the lines that differ. The answer of the process is 0 where nothing differs, 1 where something does and 2 where it could not be read.
 */
const PAYMENT_CODE = [
    'app/Services/Payments', 'app/Services/MyFatoorah', 'app/Services/Marketplace/PaymentRoutingService.php', 'app/Services/Storefront',
    'app/Http/Controllers/Payment_Methods', 'app/Http/Controllers/Admin/ThirdParty', 'app/Http/Controllers/Admin/MyFatoorah', 'app/Http/Controllers/Api',
    'app/Http/Controllers/RestAPI/v1/ConfigController.php', 'app/Http/Controllers/Web/WebController.php', 'app/Http/Requests/Admin',
    'app/Http/Middleware', 'app/Traits', 'app/Library', 'app/Enums/GlobalConstant.php', 'app/Enums/Payments', 'app/Enums/Bnpl', 'app/Enums/MyFatoorah',
    'app/Models', 'app/Utils', 'app/Providers/Payments', 'app/Console/Commands', 'config/gcc.php', 'config/myfatoorah.php', 'routes',
    'resources/views/payment', 'resources/views/payment-methods', 'resources/views/web-views', 'resources/views/admin-views/third-party/payment-method',
    'resources/themes', 'database/migrations', 'Modules',
];
/** Of folders that hold more than paying, only the files that speak of it. */
const SPEAKS_OF_PAYING = '~payment|gateway|fatoorah|bnpl|paymob|paymera|mtn.?cash|offline_payment|cash_on_delivery~i';

$options = array_filter(array_slice($argv, 1), static fn (string $argument): bool => str_starts_with($argument, '--'));
$checkouts = array_values(array_diff(array_slice($argv, 1), $options));
$same = [];
foreach ($options as $option) {
    if (str_starts_with($option, '--same=')) {
        $same = array_values(array_filter(explode(',', substr($option, 7))));
    }
}
if (count($checkouts) !== 2 || array_filter($checkouts, static fn (string $checkout): bool => !is_file("$checkout/artisan")) !== []) {
    fwrite(STDERR, "Two checkouts of the shop are needed.\n");
    exit(2);
}

$asOneShop = static function (string $text) use ($same): string {
    foreach (array_slice($same, 1) as $word) {
        $text = str_replace([$word, ucfirst($word), strtoupper($word)], [$same[0], ucfirst($same[0]), strtoupper($same[0])], $text);
    }

    return $text;
};
$filesOf = static function (string $checkout) use ($asOneShop): array {
    $files = [];
    foreach (PAYMENT_CODE as $place) {
        $path = "$checkout/$place";
        $found = is_file($path) ? [new SplFileInfo($path)] : (is_dir($path)
            ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS))
            : []);
        foreach ($found as $file) {
            if (!$file->isFile() || $file->isLink() || $file->getExtension() !== 'php') {
                continue;
            }
            $text = (string) file_get_contents($file->getPathname());
            $name = substr($file->getPathname(), strlen($checkout) + 1);
            if (preg_match(SPEAKS_OF_PAYING, $name) === 1 || preg_match(SPEAKS_OF_PAYING, $text) === 1) {
                $files[$asOneShop($name)] = $asOneShop(str_replace("\r\n", "\n", $text));
            }
        }
    }
    ksort($files);

    return $files;
};

[$one, $other] = array_map(static fn (string $checkout): array => $filesOf(rtrim($checkout, '/')), $checkouts);
$differences = 0;
foreach (array_unique([...array_keys($one), ...array_keys($other)]) as $name) {
    if (($one[$name] ?? null) === ($other[$name] ?? null)) {
        continue;
    }
    $differences++;
    if (!isset($one[$name], $other[$name])) {
        echo 'only in the ', isset($one[$name]) ? 'first' : 'second', "  $name\n";
        continue;
    }
    [$left, $right] = [explode("\n", $one[$name]), explode("\n", $other[$name])];
    [$gone, $new] = [array_diff($left, $right), array_diff($right, $left)];
    echo 'differs  ', $name, '  -', count($gone), ' +', count($new), $gone === [] && $new === [] ? ' (the same lines in another order or number)' : '', "\n";
    if (in_array('--lines', $options, true)) {
        foreach (['-' => $gone, '+' => $new] as $sign => $lines) {
            foreach ($lines as $at => $line) {
                echo "    $sign ", $at + 1, ': ', mb_strimwidth(trim($line), 0, 160, '…'), "\n";
            }
        }
    }
}
echo count($one), ' and ', count($other), " files read, $differences differ\n";
exit($differences === 0 ? 0 : 1);
