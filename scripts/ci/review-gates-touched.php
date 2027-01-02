#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace ReviewGates;

/**
 * Names the review gates a change touches, and says whether a person has written an outcome for its head (master tracker M1-13).
 *
 * `docs/gcc/REVIEW_GATES.md` says which changes a named person reads before they merge: what a seller sees and changes of an order's
 * money, the platform administrator's interface, the staged hotfix, the Arabic people read, and the money and the companies of the
 * countries. It was prose, and nothing compared a change with it: the work of all six packs reached `main` with every gate open, and no
 * line said so. This check is the line. It reads the paths a change touches, names the reviews that have to read them, and looks in each
 * review's pack for an outcome that is about exactly this head.
 *
 *   php scripts/ci/review-gates-touched.php --base=<revision> [--head=<revision>] [--root=<repository>]
 *
 * **It reports and refuses nothing until a reviewer is named, and says so in what it prints.** A gate that refuses while there is nobody
 * who could open it stops every change for good, and the answer to that is to switch the gate off. The register names the reviewer of each
 * review in a column of its own, and today that column says "nobody named" six times: naming somebody is the owner's, and no session and
 * no CI run does it. From the day a name stands there, a change that touches that review is refused here until that person has approved
 * its head, without an edit to this file. Where a review needs several people (a lawyer of each country), their names are separated by a
 * semicolon and each of them has to approve. The names are read from the register of the BASE as well as from this change's own, so that a
 * change cannot take a reviewer's name away and pass in the same step.
 *
 * **What counts as an outcome.** A row of the pack's outcome table that says who read, on which day, which head -- eight characters of the
 * commit at least -- and what they decided. A row without one of the four is reported and not counted. A review of one head says nothing
 * about the next, with one exception that the act itself makes necessary: writing the outcome moves the head, so an outcome still counts
 * for a later head when nothing but the register, the packs and the guard over them changed after the head that was read.
 *
 * What this cannot know is whether the person in the cell wrote it. That is what the link to the pull request's conversation is for, and
 * the approval that `docs/gcc/BRANCH_PROTECTION.md` asks GitHub to hold.
 *
 * Exit status: 0 nothing touched, or reported; 1 a named reviewer has not approved this head; 2 it could not run, which INCLUDES a register
 * whose table or packs cannot be read, because a check that cannot read the gates would report that none was touched.
 */
final class WhatEachReviewReads
{
    /**
     * The paths each review has to read, as patterns, each with the reason it is there.
     *
     * Named by the WORD a path carries where the subject has one -- a new seller controller or a new refund service is in the review the
     * day it is added, without an edit here -- and by the file where it has not. Tests and documents are left out: a review reads what
     * the platform does, and the two documents that ARE the subject of a review are named in it.
     *
     * The files of the pull requests each pack is about are held against these rules in tests/Fixtures/files-of-the-review-packs.json: each
     * of them is read here, or the test names the reason it is not. The files every change of the platform adds a line to -- the route
     * files, the providers, the settings files -- are such a reason, so a change to one of those alone is told of no review.
     */
    public const PATHS = [
        'R1' => [
            // What a seller, their staff and their app read and change, and the money that is theirs.
            '#^(app|routes|config|Modules|database/migrations)/.*(seller|vendor|withdraw|payout|settlement)#i',
            '#^resources/views/vendor-views/#',
            // The rule that a customer embedded in an order, a refund or a chat carries no balance, and the models that keep it: the rule
            // holds nowhere but in a model that uses the trait.
            '#^app/Traits/HidesCustomerBalances\.php$#',
            '#^app/Models/(Chatting|CustomerMarket(Loyalty|Wallet)Account|Order|OrderTransaction|RefundRequest|RestockProductCustomer|Review'
                . '|SupportTicket|User|CustomerMessage|ProductQuestion|Wholesale(Member|Request))\.php$#',
            // What makes a product, an order line, a review or a stock movement one seller's own, behind the controllers named above.
            '#^app/(Models/(OrderDetail|Product|StockMovement)|(Contracts/)?Repositories/(Order|Review)Repository(Interface)?)\.php$#',
            '#^app/Services/Marketplace/InventoryService\.php$#',
            // The money of an order after it was placed, which a seller changes as well.
            '#^app/(Services/OrderEditService|Traits/OrderEditManager)\.php$#',
        ],
        'R2' => [
            // The platform administrator's interface: its sign-in, its second factor, its grants and its audit trail.
            '#^(app|routes|config|database/migrations)/.*platform_?admin#i',
            // The countries a member of staff may act in, which the platform administrator's markets are cut from.
            '#^app/.*Staff(Countr(y|ies)|Scope)#',
            '#^(app/Services/Staff/|database/migrations/.*admin_country_scopes)#',
            // Who is let into the administration at all, and when they are asked for their password again.
            '#^app/Http/(Controllers/Admin/Auth/|Middleware/(AdminMiddleware|ModulePermissionMiddleware|EnsureAdminStepUp)\.php$)#',
            // Which route file stands behind which of those questions, and which class answers to a middleware's name.
            '#^(bootstrap/app|app/Providers/RouteServiceProvider)\.php$#',
        ],
        'R3' => [
            // The seller app's half of the same interface. It is in the app's repository, where this rule reads the same.
            '#^lib/.*platform_admin#',
        ],
        'R4' => [
            // What a stage of the hotfix is, and what puts it on the server and takes it back.
            '#^docs/gcc/(SECURITY_RELEASE_PLAN|SERVER_PREFLIGHT)\.md$#',
            '#^(scripts/deploy/|docs/gcc/tools/rehearse_release_stages\.sh$)#',
            // The one-time codes that must not reach the log, and the paid files a visitor must not reach.
            '#^app/(Services/ZenderOtpService|Http/Controllers/Vendor/Auth/ForgotPasswordController)\.php$#',
            '#^app/(Services|Console/Commands)/\w*Digital(Product)?File\w*\.php$#',
            '#^app/Utils/SharedProductFile\.php$#',
            '#^(public/)?\.htaccess$#',
        ],
        'R5' => [
            // The languages written in Arabic letters, on the server and in the two apps.
            '#^(resources|Modules/\w+(/resources)?)/lang/(sa|ae|ks)/#i',
            '#^assets/language/ar\.json$#',
            // An Arabic line added anywhere else has to reach the reader's list (arabic-review-guard.php refuses it otherwise).
            '#^docs/gcc/ARABIC_TEXT_FOR_REVIEW\.md$#',
        ],
        'R6' => [
            // Tax, refunds, invoices, the books, the balances, the currencies, the discounts, the legal texts and the selling companies.
            // Which storefront a request is of decides its company, its tax and its money, so whatever carries that word is among them.
            '#^(app|routes|config|Modules|database/migrations|resources/(views|themes))/.*'
                . '(tax(?!onom)|legal|refund|invoice|ledger|wallet|loyalty|currency|money|coupon|payout|storefront)#i',
            // The one place an order's money is worked out, the one place it is worked out again, and what an amount is converted with.
            '#^app/(Utils/(OrderManager|Convert)|Traits/OrderEditManager|Services/OrderEditService)\.php$#',
            // What starts a payment, and what writes a row of a balance beside the services above.
            '#^app/(Traits/(Payment|CustomerTrait)|Utils/(CustomerManager|module-helper))\.php$#',
            // Where an order is placed, taken at a till, edited or delivered, and where a refund of it is asked for.
            '#^app/Http/Controllers/.*/(Order|OrderEdit|POS\w*|DeliveryMan|UserProfile|Web)Controller\.php$#',
        ],
    ];

    /**
     * The reviews that have to read these paths, each with the paths that brought it in.
     *
     * @param list<string> $paths
     * @return array<string, list<string>>
     */
    public static function among(array $paths): array
    {
        $touched = [];
        foreach (self::PATHS as $review => $patterns) {
            $read = array_filter($paths, static fn (string $path): bool => self::isRead($path, $patterns));
            if ($read !== []) {
                $touched[$review] = array_values($read);
            }
        }

        return $touched;
    }

    /** @param list<string> $patterns */
    private static function isRead(string $path, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }
}

/** Git, asked without a shell. */
final class Repository
{
    public function __construct(public readonly string $root)
    {
    }

    /** The full commit a revision names, or a refusal: a shallow clone may be missing it, and that is not an answer. */
    public function commit(string $revision): string
    {
        return $this->commitOrNull($revision)
            ?? throw new \RuntimeException("'{$revision}' is not a commit this repository has (a shallow clone may be missing it).");
    }

    public function commitOrNull(string $revision): ?string
    {
        if ($revision === '' || $revision[0] === '-') {
            return null;
        }
        [$status, $output] = $this->run(['rev-parse', '--verify', '--quiet', $revision . '^{commit}']);

        return $status === 0 ? trim($output) : null;
    }

    public function mergeBase(string $one, string $other): string
    {
        [$status, $output] = $this->run(['merge-base', $one, $other]);

        return $status === 0
            ? trim($output)
            : throw new \RuntimeException("'{$one}' and '{$other}' have no common ancestor in this clone.");
    }

    /** Whether a commit is that earlier one or was built on it. */
    public function holds(string $commit, string $earlier): bool
    {
        [$status] = $this->run(['merge-base', '--is-ancestor', $earlier, $commit]);

        return $status === 0;
    }

    /** @return list<string> every path that differs between two commits, a moved file under both of its names */
    public function changedPaths(string $from, string $to): array
    {
        return array_values(array_filter(explode("\0", $this->read(['diff', '--name-only', '-z', '--no-renames', $from, $to]))));
    }

    /** A file as it stands at a commit, or null when that commit does not hold it. */
    public function fileAt(string $commit, string $path): ?string
    {
        [$status, $output] = $this->run(['show', $commit . ':' . $path]);

        return $status === 0 ? $output : null;
    }

    /** @param list<string> $arguments */
    public function read(array $arguments): string
    {
        [$status, $output, $error] = $this->run($arguments);

        return $status === 0 ? $output : throw new \RuntimeException('git ' . $arguments[0] . ' failed: ' . trim(substr($error, 0, 200)));
    }

    /**
     * @param list<string> $arguments
     * @return array{0: int, 1: string, 2: string}
     */
    private function run(array $arguments): array
    {
        $errors = tmpfile();
        $process = proc_open(['git', '-C', $this->root, '-c', 'core.quotepath=false', ...$arguments], [1 => ['pipe', 'w'], 2 => $errors], $pipes);
        if (!is_resource($process)) {
            throw new \RuntimeException('git could not be started.');
        }
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $status = proc_close($process);
        rewind($errors);

        return [$status, $output, (string) stream_get_contents($errors)];
    }
}

/** The register of the reviews and the pack of each, read from the text they hold. */
final class Register
{
    public const PATH = 'docs/gcc/REVIEW_GATES.md';

    /**
     * What changes when a person writes an outcome: the register, the packs, and the guard that keeps every pack's outcome empty until
     * somebody changes it on purpose. Nothing the platform runs.
     */
    public const RECORD = '#^(docs/gcc/(REVIEW_GATES\.md|reviews/[^/]+\.md)|'
        . 'tests/Unit/Ci/ReviewGatesHaveSomewhereToWriteTheOutcomeTest\.php)$#';

    /** What the "Named reviewer" cell says while the owner has named nobody for a review. */
    private const NOBODY = 'nobody named';

    /** @var array<string, array{title: string, pack: string, reviewers: list<string>}> */
    private array $reviews = [];

    /** @param \Closure(string): ?string $contentsOf the text of a path of the repository, null when it is not there */
    public function __construct(private readonly \Closure $contentsOf)
    {
        foreach (self::tableWith($this->contents(self::PATH), ['#', 'review', 'named reviewer', 'requested', 'outcome']) as $row) {
            if (preg_match('/^\[(R\d+)\]\((reviews\/[^)]+)\)$/', $row['#'], $link) !== 1) {
                throw new \RuntimeException(self::PATH . " has a row that links no pack: '{$row['#']}'.");
            }
            $this->reviews[$link[1]] = [
                'title' => $row['review'],
                'pack' => 'docs/gcc/' . $link[2],
                'reviewers' => mb_strtolower($row['named reviewer']) === self::NOBODY ? [] : self::people($row['named reviewer']),
            ];
        }

        $unknown = array_diff(array_keys(WhatEachReviewReads::PATHS), array_keys($this->reviews));
        if ($unknown !== []) {
            throw new \RuntimeException(self::PATH . ' has no row for ' . implode(', ', $unknown) . '.');
        }
    }

    /** The register in the working tree of a repository. */
    public static function in(Repository $repository): self
    {
        return new self(static fn (string $path): ?string => is_file("{$repository->root}/{$path}")
            ? (string) file_get_contents("{$repository->root}/{$path}")
            : null);
    }

    /**
     * The people named at a commit, review by review: none where that commit's register names nobody, or is from before it had the column.
     *
     * @return array<string, list<string>>
     */
    public static function reviewersAt(Repository $repository, string $commit): array
    {
        $text = (string) $repository->fileAt($commit, self::PATH);
        if (stripos($text, '| Named reviewer |') === false) {
            return [];
        }

        return array_map(static fn (array $review): array => $review['reviewers'], (new self(static fn (): string => $text))->reviews);
    }

    /** @return list<string> the people the owner named for a review, none while nobody is */
    public function reviewersOf(string $review): array
    {
        return $this->reviews[$review]['reviewers'];
    }

    public function titleOf(string $review): string
    {
        return $this->reviews[$review]['title'];
    }

    /** @return list<string> the reviews whose pack names this head among those it is about */
    public function reviewsThatName(string $head): array
    {
        return array_values(array_filter(array_keys($this->reviews), function (string $review) use ($head): bool {
            preg_match_all('/`([0-9a-f]{7,40})`/', $this->contents($this->reviews[$review]['pack']), $named);

            return array_filter($named[1], static fn (string $commit): bool => str_starts_with($head, $commit)) !== [];
        }));
    }

    /** @return list<Outcome> every row somebody has written in the outcome table of a review's pack, complete or not, oldest first */
    public function outcomesOf(string $review): array
    {
        $rows = self::tableWith($this->contents($this->reviews[$review]['pack']), ['reviewer', 'date', 'head read', 'outcome']);
        $written = array_filter($rows, static fn (array $row): bool => implode('', $row) !== '');

        return array_values(array_map(static fn (array $row): Outcome => new Outcome(
            reviewer: $row['reviewer'],
            date: $row['date'],
            heads: preg_match_all('/\b[0-9a-f]{8,40}\b/', $row['head read'], $found) > 0 ? $found[0] : [],
            decision: $row['outcome'],
        ), $written));
    }

    /** @return list<string> */
    private static function people(string $cell): array
    {
        return array_values(array_filter(array_map(trim(...), explode(';', $cell))));
    }

    private function contents(string $path): string
    {
        return ($this->contentsOf)($path) ?? throw new \RuntimeException("{$path} is not there, so the gates cannot be read.");
    }

    /**
     * The rows of the first table whose header holds all of these columns, keyed by the header in small letters.
     *
     * @param list<string> $columns
     * @return list<array<string, string>>
     */
    private static function tableWith(string $text, array $columns): array
    {
        $header = null;
        $rows = [];
        foreach (explode("\n", $text) as $line) {
            $cells = str_starts_with($line, '|') ? array_map(trim(...), preg_split('/(?<!\\\\)\|/', substr(trim($line), 1, -1))) : [];
            if ($header !== null && $cells === []) {
                return $rows;
            }
            if ($header !== null && preg_match('/^:?-+:?$/', $cells[0]) !== 1) {
                $rows[] = array_combine($header, array_slice(array_pad($cells, count($header), ''), 0, count($header)));
            }
            $names = array_map(self::columnName(...), $cells);
            if ($header === null && array_diff($columns, $names) === []) {
                $header = $names;
            }
        }

        return $header !== null ? $rows : throw new \RuntimeException("no table with the columns '" . implode("', '", $columns) . "' was found.");
    }

    /** A pack's first column is a reviewer, a reviewer of a role or a reader, and its heads are one or several: they are the same columns. */
    private static function columnName(string $cell): string
    {
        $name = mb_strtolower(trim((string) preg_replace('/\s*\([^)]*\)$/', '', $cell)));

        return ['reader' => 'reviewer', 'heads read' => 'head read'][$name] ?? $name;
    }
}

/** What one person wrote about the heads they read. */
final class Outcome
{
    /** @param list<string> $heads */
    public function __construct(
        public readonly string $reviewer,
        public readonly string $date,
        public readonly array $heads,
        public readonly string $decision,
    ) {
    }

    /** Whether it says who read, on which day, which head, and what they decided. */
    public function isComplete(): bool
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $this->date);

        return $this->reviewer !== '' && $this->decision !== '' && $this->heads !== [] && $day !== false && $day->format('Y-m-d') === $this->date;
    }

    /** "approved" and "approved with changes" open a gate; a refusal, or any other word, does not. */
    public function approves(): bool
    {
        return preg_match('/^approved\b/i', $this->decision) === 1;
    }

    /** Whether this is what that person wrote. A role or a country behind the name, in brackets, is not part of the name. */
    public function isBy(string $person): bool
    {
        return self::nameIn($this->reviewer) === self::nameIn($person);
    }

    /** Whether this is about that head: the head itself, or one that differs from the head that was read in nothing but the record of it. */
    public function isAbout(string $head, Repository $repository): bool
    {
        foreach ($this->heads as $read) {
            if (str_starts_with($head, $read) || self::onlyTheRecordDiffers($read, $head, $repository)) {
                return true;
            }
        }

        return false;
    }

    private static function onlyTheRecordDiffers(string $read, string $head, Repository $repository): bool
    {
        if ($repository->commitOrNull($read) === null || $repository->commitOrNull($head) === null) {
            return false;
        }

        return preg_grep(Register::RECORD, $repository->changedPaths($read, $head), PREG_GREP_INVERT) === [];
    }

    private static function nameIn(string $cell): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s*\([^)]*\)$/', '', $cell)));
    }
}

/** One review a change touches: what brought it in, who is named for it, and what was written about this head. */
final class Gate
{
    private const SAMPLE = 3;

    /**
     * @param list<string> $paths
     * @param list<string> $reviewers
     * @param list<Outcome> $outcomes complete, and about this head
     */
    public function __construct(
        private readonly string $review,
        private readonly string $title,
        private readonly array $paths,
        private readonly array $reviewers,
        private readonly array $outcomes,
        private readonly int $notCounted,
        private readonly string $head,
    ) {
    }

    /** Whether nobody has approved this head, or somebody who is named for it has not. */
    public function isOpen(): bool
    {
        return $this->reviewers === [] ? !$this->isApprovedIn($this->outcomes) : $this->waitsFor() !== [];
    }

    /** Whether this gate stops the change: somebody is named for it and has not approved this head. */
    public function refuses(): bool
    {
        return $this->reviewers !== [] && $this->isOpen();
    }

    public function describe(): string
    {
        $more = count($this->paths) - self::SAMPLE;
        $lines = [
            "  {$this->review}  {$this->title}",
            '      ' . count($this->paths) . ' path(s): ' . implode(', ', array_slice($this->paths, 0, self::SAMPLE))
                . ($more > 0 ? " and {$more} more" : ''),
            '      ' . $this->state(),
        ];
        if ($this->notCounted > 0) {
            $lines[] = "      {$this->notCounted} row(s) of the pack do not say who read, when, which head and what was decided, and are not counted";
        }

        return implode("\n", $lines) . "\n";
    }

    /** One line, for the annotation of a CI run. */
    public function summary(): string
    {
        return "{$this->review} ({$this->title}): " . $this->state();
    }

    private function state(): string
    {
        $written = array_map(static fn (Outcome $said): string => "{$said->reviewer} on {$said->date}: {$said->decision}", $this->outcomes);
        $said = $written === [] ? 'no outcome is recorded for head ' . substr($this->head, 0, 8) : 'about this head, ' . implode('; ', $written);

        return $said . match (true) {
            $this->reviewers === [] => ', and nobody is named to read it',
            $this->isOpen() => ', and it waits for ' . implode(' and ', $this->waitsFor()),
            default => '',
        };
    }

    /** @return list<string> the people named for this review who have not approved this head */
    private function waitsFor(): array
    {
        return array_values(array_filter($this->reviewers, fn (string $person): bool => !$this->isApprovedIn(
            array_filter($this->outcomes, static fn (Outcome $outcome): bool => $outcome->isBy($person))
        )));
    }

    /** @param array<Outcome> $outcomes the last word about a head is the one that stands */
    private function isApprovedIn(array $outcomes): bool
    {
        return $outcomes !== [] && end($outcomes)->approves();
    }
}

/** @return list<Gate> the reviews a change touches, each with what the register says about its head */
function gatesOf(Repository $repository, string $base, string $head): array
{
    $register = Register::in($repository);
    $namedBefore = Register::reviewersAt($repository, $base);
    $gates = [];

    foreach (WhatEachReviewReads::among($repository->changedPaths($repository->mergeBase($base, $head), $head)) as $review => $paths) {
        $written = $register->outcomesOf($review);
        $complete = array_filter($written, static fn (Outcome $outcome): bool => $outcome->isComplete());
        $gates[] = new Gate(
            review: $review,
            title: $register->titleOf($review),
            paths: $paths,
            reviewers: array_values(array_unique([...$namedBefore[$review] ?? [], ...$register->reviewersOf($review)])),
            outcomes: array_values(array_filter($complete, static fn (Outcome $outcome): bool => $outcome->isAbout($head, $repository))),
            notCounted: count($written) - count($complete),
            head: $head,
        );
    }

    return $gates;
}

/** @param list<string> $argv */
function main(array $argv): int
{
    $options = getopt('', ['base:', 'head:', 'root:']);
    if (!is_string($options['base'] ?? null)) {
        fwrite(STDERR, "review-gates-touched: --base=<revision> is required.\n");

        return 2;
    }

    try {
        $repository = new Repository(is_string($options['root'] ?? null) ? $options['root'] : dirname(__DIR__, 2));
        $head = $repository->commit(is_string($options['head'] ?? null) ? $options['head'] : 'HEAD');
        $gates = gatesOf(repository: $repository, base: $repository->commit($options['base']), head: $head);
    } catch (\RuntimeException $exception) {
        fwrite(STDERR, 'review-gates-touched: ' . $exception->getMessage() . "\n");

        return 2;
    }

    return report($gates);
}

/** @param list<Gate> $gates */
function report(array $gates): int
{
    if ($gates === []) {
        fwrite(STDOUT, 'review-gates-touched: this change touches none of the reviews of ' . Register::PATH . ".\n");

        return 0;
    }

    fwrite(STDOUT, 'review-gates-touched: this change touches ' . count($gates) . ' review(s) of ' . Register::PATH . ".\n\n");
    foreach ($gates as $gate) {
        fwrite(STDOUT, $gate->describe());
        if ($gate->isOpen() && getenv('GITHUB_ACTIONS') === 'true') {
            fwrite(STDOUT, ($gate->refuses() ? '::error' : '::warning') . ' title=A review gate is open::' . $gate->summary() . "\n");
        }
    }

    $refused = array_filter($gates, static fn (Gate $gate): bool => $gate->refuses());
    $open = array_filter($gates, static fn (Gate $gate): bool => $gate->isOpen());
    fwrite(STDOUT, "\n" . match (true) {
        $refused !== [] => 'REFUSED: ' . count($refused) . " of them waits for a person who is named. They write the outcome in the review's\n"
            . "pack: their name, the day, the head they read and what they decided.\n",
        $open !== [] => "NO REVIEWER IS NAMED for the open reviews above, so this check only REPORTS and refuses nothing. An open gate is not a\n"
            . "pass: it says that nobody has read this. Once the owner names a person in the register, a change that touches that review is\n"
            . "refused here until they have approved its head.\n",
        default => "Every one of them is approved for this head.\n",
    });

    return $refused === [] ? 0 : 1;
}

if (PHP_SAPI === 'cli' && isset($_SERVER['argv'][0]) && realpath($_SERVER['argv'][0]) === realpath(__FILE__)) {
    exit(main($_SERVER['argv']));
}
