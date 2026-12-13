<?php

/**
 * Which money rule is written out twice -- the net that found two of round 19's three findings.
 *
 * A rule copied into two places is a rule that gets corrected in one of them. Both money defects of round 19 were that shape:
 * `OrderManager::redeemReferralDiscount` and `CustomerManager::getReferralDiscountAmount` held the same referral discount, and a
 * correction of 2026-11-28 (`dd1ea036`) reached one of them, so a Kuwaiti customer was QUOTED a discount the order writer then refused
 * to charge. Nothing in the suite could see it, because each half was right about itself.
 *
 * WHY IT COUNTS COMMON TOKEN RUNS AND NOT METHOD SIMILARITY. Measured on the tree before the fix (`fd44e492~1`): the two referral
 * methods score **0.22** on shingle Jaccard over their whole bodies -- far below any threshold a reader would trust -- because one is a
 * 30-line method and the other is a 23-line ladder copied into a longer one. The same pair shares **79 distinct runs of 25 normalised
 * tokens**, which put it in the top handful of the whole application. Whole-method similarity cannot find a ladder copied INTO a bigger
 * method; a long common run can, and the run length is what makes it specific: 25 tokens is about three lines of real arithmetic, which
 * two independent methods do not share by accident.
 *
 * Normalised means: comments and whitespace dropped, and every variable read as `$`, so renaming the variables of a copy does not hide
 * it. Only methods whose body mentions money at all are read, which is the difference between a few thousand candidates and all of them.
 *
 * Usage, from the repository root:
 *
 *     php docs/gcc/tools/which_figures_are_worked_out_twice.php                 # app/ and Modules/, runs of 25 tokens, top 40 pairs
 *     php docs/gcc/tools/which_figures_are_worked_out_twice.php --run=18 --top=5
 *     php docs/gcc/tools/which_figures_are_worked_out_twice.php --where=app/Services
 *
 * It is a suggestion and never a gate: two methods may share a long run and be right to -- three wallet writers that all delegate to
 * `CustomerWalletWriter::write`, two report formatters that are deliberately byte-identical, two POS readers that both hand the question
 * to `POSService::getCouponCalculation`. Every one of those was checked by hand when this net was first run on 2026-12-09 and every one
 * was clean, which is what a real negative result looks like. What the net does is put the few pairs worth reading at the top of a list.
 */

$options = getopt('', ['run::', 'top::', 'where::', 'money::']) ?: [];
$runLength = max(6, (int) ($options['run'] ?? 25));
$top = max(1, (int) ($options['top'] ?? 40));
$where = array_filter(explode(',', (string) ($options['where'] ?? 'app,Modules')));
$money = (string) ($options['money'] ?? '#(discount|tax|amount|price|commission|wallet|balance|total|charge|fee|refund|payout|rate|point)#i');

/**
 * The method's tokens with everything a copy can rename taken out: no comments, no whitespace, every variable the same word.
 *
 * @return list<string>
 */
function normalisedTokensOf(string $body): array
{
    $tokens = [];

    foreach (token_get_all('<?php ' . $body) as $token) {
        if (!is_array($token)) {
            $tokens[] = $token;
            continue;
        }

        [$id, $text] = $token;
        if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $tokens[] = $id === T_VARIABLE ? '$' : $text;
    }

    return $tokens;
}

/** The body of each function declared in this file, from its opening brace to the brace that closes it. */
function methodBodiesOf(string $source): array
{
    if (!preg_match_all('/function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $source, $matches, PREG_OFFSET_CAPTURE)) {
        return [];
    }

    $bodies = [];
    $length = strlen($source);

    foreach ($matches[1] as $index => [$name, $_]) {
        $open = strpos($source, '{', $matches[0][$index][1]);
        if ($open === false) {
            continue;
        }

        $depth = 0;
        $close = null;
        for ($position = $open; $position < $length; $position++) {
            if ($source[$position] === '{') {
                $depth++;
            } elseif ($source[$position] === '}') {
                $depth--;

                if ($depth === 0) {
                    $close = $position;
                    break;
                }
            }
        }

        if ($close !== null) {
            $bodies[] = [$name, substr($source, $open, $close - $open + 1)];
        }
    }

    return $bodies;
}

$methods = [];

foreach ($where as $directory) {
    if (!is_dir($directory)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $source = file_get_contents($file->getPathname());

        foreach (methodBodiesOf($source) as [$name, $body]) {
            if ($money !== '' && !preg_match($money, $body)) {
                continue;
            }

            $tokens = normalisedTokensOf($body);
            if (count($tokens) < $runLength + 5) {
                continue;
            }

            $methods[] = [
                'where' => str_replace(getcwd() . '/', '', $file->getPathname()) . '::' . $name,
                'tokens' => $tokens,
            ];
        }
    }
}

// Every run of `$runLength` tokens, by its hash, with the methods that hold it: an inverted index, so no pair is ever compared.
$holdersOfARun = [];

foreach ($methods as $index => $method) {
    $alreadyCounted = [];
    $last = count($method['tokens']) - $runLength;

    for ($start = 0; $start <= $last; $start++) {
        $hash = crc32(implode(' ', array_slice($method['tokens'], $start, $runLength)));
        if (isset($alreadyCounted[$hash])) {
            continue;
        }

        $alreadyCounted[$hash] = true;
        $holdersOfARun[$hash][$index] = true;
    }
}

$runsSharedByAPair = [];

foreach ($holdersOfARun as $holders) {
    $holders = array_keys($holders);

    // A run six methods hold is boilerplate -- a validation list, a view's compact() -- and not a rule written twice.
    if (count($holders) < 2 || count($holders) > 6) {
        continue;
    }

    foreach ($holders as $one) {
        foreach ($holders as $other) {
            if ($one < $other) {
                $runsSharedByAPair[$one . ':' . $other] = ($runsSharedByAPair[$one . ':' . $other] ?? 0) + 1;
            }
        }
    }
}

arsort($runsSharedByAPair);

echo count($methods), ' methods that mention money read; ', count($runsSharedByAPair), ' pairs share a run of ', $runLength, " normalised tokens\n\n";

$shown = 0;
foreach ($runsSharedByAPair as $pair => $runs) {
    [$one, $other] = array_map('intval', explode(':', $pair));
    if ($methods[$one]['where'] === $methods[$other]['where']) {
        continue;
    }

    printf("  %4d shared runs  %s\n                   %s\n", $runs, $methods[$one]['where'], $methods[$other]['where']);

    if (++$shown >= $top) {
        break;
    }
}

echo "\nRead the top pairs. A pair that both delegate to one writer is clean; a pair that each work the figure out is the finding.\n";
