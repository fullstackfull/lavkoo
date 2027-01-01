<?php

/**
 * The table of docs/payments/pay-later.md: which company that lends is carried by which gateway of Egypt, and what the papers of that gateway say of it.
 *
 *   php scripts/payments/programme_table.php [--write | --check]
 *
 * `--write` puts the table between the two marks of the page, `--check` answers 1 where the page says something else than the code.
 */

use App\Enums\Bnpl\PlansAreSeen;
use App\Enums\Bnpl\ProgrammeStanding;
use App\Enums\Bnpl\SaidByAProvider;
use App\Services\Payments\Bnpl\Plans\ProgrammeAt;
use App\Services\Payments\Bnpl\Plans\ProgrammeRegister;
use App\Services\Payments\Bnpl\Plans\ProgrammesOfEgypt;

require __DIR__ . '/../../vendor/autoload.php';

const PAGE = __DIR__ . '/../../docs/payments/pay-later.md';
const FROM = '<!-- table: php scripts/payments/programme_table.php -->';
const TO = '<!-- end of the table -->';

$said = static fn (SaidByAProvider $answer): string => match ($answer) {
    SaidByAProvider::YES => 'yes',
    SaidByAProvider::NO => 'no',
    SaidByAProvider::NOT_SAID => 'not said',
};
$row = static fn (ProgrammeAt $one): array => [
    $one->programme->value,
    $one->gateway,
    match ($one->standing) {
        ProgrammeStanding::DOCUMENTED => 'documented',
        ProgrammeStanding::NEEDS_THE_CONTRACT => 'needs the contract',
        ProgrammeStanding::NEEDS_A_DOCUMENT => 'needs a document',
    },
    match ($one->plans) {
        PlansAreSeen::BEFORE_PAYING => 'before paying',
        PlansAreSeen::WHEN_PAYING => 'when paying',
        PlansAreSeen::NOT_SAID => 'not said',
    },
    $said($one->inItsAppPackage),
    ($one->least ?? $one->greatest) === null ? 'not said' : ($one->least ?? '0') . ' – ' . ($one->greatest ?? '…'),
    $said($one->cancels),
    $said($one->givesBack),
    $said($one->givesBackAPart),
    $one->accountField === null ? '' : "`{$one->accountField}`",
    "[{$one->readOn}]({$one->source})",
];
$lines = [
    ['Programme', 'Gateway', 'Papers', 'Plans are seen', 'In its app package', 'Limits', 'Cancel', 'Whole refund', 'Part refund', 'Field of the account', 'Read'],
    array_fill(0, 11, '---'),
    ...array_map($row, (new ProgrammeRegister(new ProgrammesOfEgypt()))->all()),
];
$table = implode("\n", array_map(static fn (array $cells): string => '| ' . implode(' | ', $cells) . ' |', $lines));

$page = (string) file_get_contents(PAGE);
$from = strpos($page, FROM);
$to = strpos($page, TO);
if ($from === false || $to === false) {
    fwrite(STDERR, "The page has lost the marks of its table.\n");
    exit(1);
}
$written = substr($page, 0, $from + strlen(FROM)) . "\n" . $table . "\n" . substr($page, $to);

if (in_array('--write', $argv, true)) {
    file_put_contents(PAGE, $written);
} elseif (in_array('--check', $argv, true)) {
    echo $written === $page ? "The page says what the code says.\n" : "The page is older than the code: run it with --write.\n";
    exit($written === $page ? 0 : 1);
} else {
    echo $table, "\n";
}
