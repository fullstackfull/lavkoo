<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReviewGates\Register;
use ReviewGates\Repository;
use ReviewGates\WhatEachReviewReads;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\WorksInAThrowawayRepository;
use Tests\Support\WritesAReviewRegister;

require_once dirname(__DIR__, 3) . '/scripts/ci/review-gates-touched.php';

/**
 * A change is told which of the reviews R1 to R6 it touches, and whether a person has written an outcome about its head (M1-13).
 *
 * The register named the gates and nothing compared a change with it, so the work of all six packs reached `main` with every gate open and
 * no line said so. `scripts/ci/review-gates-touched.php` is that line. Two promises are held here, and they pull in opposite directions:
 *
 *  - while the register names nobody it REPORTS and refuses nothing, and says that this is what it does. A gate that refuses while there is
 *    nobody who could open it stops every change for good;
 *  - from the day the owner names a person it refuses a change that touches their review until that person approved exactly this head,
 *    without an edit to the script. What counts as an approval is therefore tested now, before anybody is named.
 *
 * Every case drives the real script over real git in a throwaway repository. The rule for the paths is held against this repository.
 */
class TheReviewGatesAChangeTouchesAreNamedTest extends TestCase
{
    use WorksInAThrowawayRepository;
    use WritesAReviewRegister;

    private const SCRIPT = __DIR__ . '/../../../scripts/ci/review-gates-touched.php';

    private const SELLER_FILE = 'app/Http/Controllers/RestAPI/v3/seller/ProductController.php';

    /** The rules whose subject is in a Flutter repository, so no path of this one matches them: the shell of R3 and an app's Arabic of R5. */
    private const READS_AN_APP = ['#^lib/.*platform_admin#', '#^assets/language/ar\.json$#'];

    /** The code each pull request of a pack changed, as GitHub lists it: tests, documents and the language files (which are R5's) left out. */
    private const FILES_OF_THE_PACKS = 'tests/Fixtures/files-of-the-review-packs.json';

    /** Files every change of the platform adds a line to: a review that read them would read every change, and nobody could keep it. */
    private const EVERY_CHANGE_TOUCHES_IT = 'the shared list each change adds a line to; what the line names is read where it is written';

    /**
     * The files of a pack its own review does not read, as patterns, each with the reason.
     *
     * @var array<string, array<string, string>>
     */
    private const NOT_READ_BY_ITS_REVIEW = [
        'R1' => [],
        'R2' => [
            '#^(\.env\.example|\.github/workflows/ci\.yml|config/gcc\.php|app/Providers/AppServiceProvider\.php)$#' => self::EVERY_CHANGE_TOUCHES_IT
                . '. A switch that ships on is refused by EveryGccSwitchShipsOffUnlessItIsDeclaredOnTest',
            '#^app/(Http/Controllers/Admin|Models|Repositories|Services/(ProductService|Storefront/ProductCountry)\.php)#' => 'asks the rule for the '
                . 'countries of an employee, which is read where it is written; the route inventories of tests/Feature/StaffScope hold who asks it',
            '#^app/Services/DeveloperPortal/#' => 'says on a page of documentation which sign-in a route asks for, and signs nobody in',
        ],
        'R3' => [
            '#^(\.github/workflows/ci\.yml|lib/di_container\.dart)$#' => self::EVERY_CHANGE_TOUCHES_IT,
            '#^lib/(features/auth/screens/login_screen|common/basewidgets/textfeild/custom_text_feild_widget)\.dart$#' => 'the seller\'s own '
                . 'sign-in, which holds the link to the shell, and a text field every form uses; the shell itself is read',
        ],
        'R4' => [
            '#^#' => 'the hotfix line as a whole. The review reads a stage of it as the difference against the server baseline, from frozen commits; '
                . 'on main the same files are the ordinary code of the platform, under whatever review reads them there',
        ],
        'R6' => [
            '#^(\.env\.example|\.github/workflows/ci\.yml|config/gcc\.php|bootstrap/app\.php|app/Providers/\w+\.php|routes/(admin|web)/routes\.php'
                . '|routes/rest_api/v1/api\.php)$#' => self::EVERY_CHANGE_TOUCHES_IT,
            '#^resources/views/(admin-views/custom-role/|layouts/admin/partials/v2/)#' => self::EVERY_CHANGE_TOUCHES_IT . ' (a permission, a menu)',
            '#^app/(Http/Controllers/(Web/PageController|Admin/Vendor/VendorController)|Models/(Product|Seller|ShippingType)|Services/ProductService'
                . '|Services/Theme/SectionDataResolver|Traits/CacheManagerTrait|Utils/settings)\.php$#' => 'hands the question to a class of '
                . 'app/Services/Storefront or of the companies, which is read, and works out no amount itself',
            '#^resources/(themes/default/web-views/(customer-views/auth/register|partials/_order-summary)|views/admin-views/product/list)\.blade#' =>
                'shows a link or a figure that a class of app/Services/Storefront worked out, which is read',
        ],
    ];

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startARepository();
        $this->base = $this->commit([...$this->registerNaming(), ...$this->sixEmptyPacks()], 'the register');
    }

    protected function tearDown(): void
    {
        $this->removeTheRepository();
        parent::tearDown();
    }

    public function test_a_change_is_told_which_reviews_it_touches_and_that_nobody_is_named_to_read_it(): void
    {
        $head = $this->commit([self::SELLER_FILE => "<?php\n", 'app/Services/Tax/Rate.php' => "<?php\n"], 'money of a seller, and a tax');

        $run = $this->check();

        $this->assertSame(0, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
        $this->assertStringContainsString('touches 2 review(s)', $run->getOutput());
        $this->assertStringContainsString("R1  the review R1\n      1 path(s): " . self::SELLER_FILE, $run->getOutput());
        $this->assertStringContainsString("R6  the review R6\n      1 path(s): app/Services/Tax/Rate.php", $run->getOutput());
        $this->assertStringContainsString('no outcome is recorded for head ' . substr($head, 0, 8) . ', and nobody is named', $run->getOutput());
        $this->assertStringContainsString('NO REVIEWER IS NAMED', $run->getOutput());
        $this->assertStringContainsString('only REPORTS and refuses nothing', $run->getOutput(), 'it does not say that it refuses nothing');
        $this->assertStringContainsString('An open gate is not a', $run->getOutput(), 'a green check that says no more reads as a pass');
    }

    public function test_a_change_that_no_review_reads_is_told_so(): void
    {
        $unread = ['app/Services/StockService.php' => "<?php\n", 'tests/Feature/SellerPayoutTest.php' => "<?php\n"];
        $this->commit($unread, 'neither is read by a review');

        $run = $this->check();

        $this->assertSame(0, $run->getExitCode(), $run->getErrorOutput());
        $this->assertStringContainsString('touches none of the reviews', $run->getOutput());
    }

    public function test_only_what_the_change_itself_brought_is_read(): void
    {
        $this->git('checkout', '-q', '-b', 'change');
        $this->commit([self::SELLER_FILE => "<?php\n"], 'the change');
        $this->git('checkout', '-q', 'main');
        $this->base = $this->commit(['routes/rest_api/platform_admin.php' => "<?php\n"], 'main moved on after the change was cut');
        $this->git('checkout', '-q', 'change');

        $run = $this->check();

        $this->assertStringContainsString('  R1  ', $run->getOutput());
        $this->assertStringNotContainsString('  R2  ', $run->getOutput(), 'what main gained meanwhile is not what this change asks to be read');
    }

    public function test_a_file_moved_out_of_a_reviews_reach_is_still_read_by_it(): void
    {
        $this->base = $this->commit([self::SELLER_FILE => "<?php\n\n// what a seller is paid\n"], 'the file is there');
        $this->git('mv', self::SELLER_FILE, 'Elsewhere.php');
        $this->commit([], 'the same file under a name no review reads');

        $this->assertStringContainsString("R1  the review R1\n      1 path(s): " . self::SELLER_FILE, $this->check()->getOutput());
    }

    public function test_a_change_waits_for_the_person_the_owner_named(): void
    {
        $this->base = $this->commit($this->registerNaming(['R1' => 'A. Reader (finance)']), 'the owner names a reviewer');
        $head = $this->commit([self::SELLER_FILE => "<?php\n"], 'the change');

        $waiting = $this->check();
        $this->assertSame(1, $waiting->getExitCode(), $waiting->getOutput() . $waiting->getErrorOutput());
        $this->assertStringContainsString('it waits for A. Reader (finance)', $waiting->getOutput());
        $this->assertStringContainsString('REFUSED', $waiting->getOutput());
        $this->assertStringNotContainsString('NO REVIEWER IS NAMED', $waiting->getOutput());

        // Writing the outcome moves the head, and nothing but the record changed after the head that was read.
        $this->commit($this->packSaying(review: 'R1', rows: $this->outcome(reviewer: 'A. Reader', head: $head)), 'the reviewer writes the outcome');
        $approved = $this->check();
        $this->assertSame(0, $approved->getExitCode(), $approved->getOutput() . $approved->getErrorOutput());
        $this->assertStringContainsString('approved for this head', $approved->getOutput());

        $this->commit([self::SELLER_FILE => "<?php\n\n// one line more\n"], 'code after the reading');
        $moved = $this->check();
        $this->assertSame(1, $moved->getExitCode(), 'an approval of one head says nothing about the code that came after it');
    }

    public function test_a_review_nobody_is_named_for_does_not_refuse_beside_one_that_does(): void
    {
        $this->base = $this->commit($this->registerNaming(['R1' => 'A. Reader']), 'one reviewer is named');
        $this->commit(['app/Services/Tax/Rate.php' => "<?php\n"], 'a change of the other review');

        $run = $this->check();

        $this->assertSame(0, $run->getExitCode(), $run->getOutput());
        $this->assertStringContainsString('NO REVIEWER IS NAMED', $run->getOutput());
    }

    /** @return array<string, array{0: string, 1: bool}> a row of the pack, HEAD being the head that was read, and whether it says enough to count */
    public static function rowsThatOpenNoGate(): array
    {
        return [
            'nobody is said to have read' => ['|  | 2026-12-02 | `HEAD` | approved | link |', false],
            'no day' => ['| A. Reader |  | `HEAD` | approved | link |', false],
            'a day no calendar has' => ['| A. Reader | 2026-02-30 | `HEAD` | approved | link |', false],
            'no head' => ['| A. Reader | 2026-12-02 |  | approved | link |', false],
            'a head too short to be one commit' => ['| A. Reader | 2026-12-02 | `HEA` | approved | link |', false],
            'nothing decided' => ['| A. Reader | 2026-12-02 | `HEAD` |  | link |', false],
            'refused' => ['| A. Reader | 2026-12-02 | `HEAD` | refused: the balance is shown | link |', true],
            'a word that is no approval' => ['| A. Reader | 2026-12-02 | `HEAD` | not approved | link |', true],
            'another person' => ['| B. Passer | 2026-12-02 | `HEAD` | approved | link |', true],
            'another head' => ['| A. Reader | 2026-12-02 | `BASE` | approved | link |', true],
            'approved first and refused later' => [
                "| A. Reader | 2026-12-02 | `HEAD` | approved | link |\n| A. Reader | 2026-12-03 | `HEAD` | refused after all | link |", true,
            ],
        ];
    }

    #[DataProvider('rowsThatOpenNoGate')]
    public function test_an_outcome_that_is_not_that_persons_approval_of_this_head_opens_no_gate(string $row, bool $counted): void
    {
        $this->base = $this->commit($this->registerNaming(['R1' => 'A. Reader']), 'the owner names a reviewer');
        $head = $this->commit([self::SELLER_FILE => "<?php\n"], 'the change');
        $written = strtr($row, ['HEAD' => substr($head, 0, 8), 'HEA' => substr($head, 0, 7), 'BASE' => substr($this->base, 0, 8)]);
        $this->commit($this->packSaying(review: 'R1', rows: $written . "\n"), 'a row in the pack');

        $run = $this->check();

        $this->assertSame(1, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
        $counted
            ? $this->assertStringNotContainsString('are not counted', $run->getOutput())
            : $this->assertStringContainsString('1 row(s) of the pack do not say who read, when, which head and what was decided', $run->getOutput());
    }

    public function test_a_review_of_two_people_waits_for_both(): void
    {
        $this->base = $this->commit($this->registerNaming(['R6' => 'A. Reader; B. Lawyer (Kuwait)']), 'two people read this review');
        $head = $this->commit(['app/Services/Tax/Rate.php' => "<?php\n"], 'the change');
        $this->commit($this->packSaying(review: 'R6', rows: $this->outcome(reviewer: 'A. Reader', head: $head)), 'one of them has read it');

        $half = $this->check();
        $this->assertSame(1, $half->getExitCode(), $half->getOutput());
        $this->assertStringContainsString('it waits for B. Lawyer (Kuwait)', $half->getOutput());

        $both = $this->outcome(reviewer: 'A. Reader', head: $head)
            . $this->outcome(reviewer: 'B. Lawyer (Kuwait)', head: $head, decision: 'approved with changes');
        $this->commit($this->packSaying(review: 'R6', rows: $both), 'and so has the other');
        $this->assertSame(0, $this->check()->getExitCode());
    }

    public function test_a_change_cannot_take_a_reviewers_name_away_and_pass_in_the_same_step(): void
    {
        $this->base = $this->commit($this->registerNaming(['R1' => 'A. Reader']), 'the owner names a reviewer');
        $this->commit([self::SELLER_FILE => "<?php\n", ...$this->registerNaming()], 'the change, which also empties the name');

        $run = $this->check();

        $this->assertSame(1, $run->getExitCode(), $run->getOutput());
        $this->assertStringContainsString('it waits for A. Reader', $run->getOutput());
    }

    public function test_the_annotation_of_a_run_says_whether_the_gate_refuses(): void
    {
        $said = 'title=A review gate is open::R1 (the review R1): no outcome is recorded';
        $this->commit([self::SELLER_FILE => "<?php\n"], 'the change');
        $this->assertStringContainsString("::warning {$said}", $this->check(inCi: true)->getOutput());

        $this->commit($this->registerNaming(['R1' => 'A. Reader']), 'the owner names a reviewer');
        $this->assertStringContainsString("::error {$said}", $this->check(inCi: true)->getOutput());
        $this->assertStringNotContainsString('::', $this->check()->getOutput(), 'the annotations are for a CI run');
    }

    /** @return array<string, array{0: array<string, string>, 1: string}> what replaces a file, and what the refusal says */
    public static function registersThatCannotBeRead(): array
    {
        $header = "| # | Review | Named reviewer | Requested | Outcome |\n|---|---|---|---|---|\n";

        return [
            'the column of the names is gone' => [
                ['docs/gcc/REVIEW_GATES.md' => "| # | Review | Requested | Outcome |\n|---|---|---|---|\n| [R1](reviews/R1.md) | x | no | none |\n"],
                'no table with the columns',
            ],
            'a review has no row' => [
                ['docs/gcc/REVIEW_GATES.md' => $header . "| [R1](reviews/R1.md) | x | nobody named | no | none |\n"],
                'has no row for R2, R3, R4, R5, R6',
            ],
            'a row links no pack' => [
                ['docs/gcc/REVIEW_GATES.md' => $header . "| R1 | x | nobody named | no | none |\n"],
                'has a row that links no pack',
            ],
            'the pack has no outcome column' => [
                ['docs/gcc/reviews/R1.md' => "| Reviewer | Date | Head read | Link |\n|---|---|---|---|\n| | | | |\n"],
                'no table with the columns',
            ],
        ];
    }

    /** @param array<string, string> $files */
    #[DataProvider('registersThatCannotBeRead')]
    public function test_a_register_it_cannot_read_stops_the_check_instead_of_passing_the_change(array $files, string $because): void
    {
        $this->commit([self::SELLER_FILE => "<?php\n", ...$files], 'the change, and a register that lost something');

        $run = $this->check();

        $this->assertSame(2, $run->getExitCode(), $run->getOutput());
        $this->assertStringContainsString($because, $run->getErrorOutput());
    }

    public function test_a_base_this_clone_does_not_hold_stops_the_check(): void
    {
        $this->base = str_repeat('d', 40);

        $run = $this->check();

        $this->assertSame(2, $run->getExitCode());
        $this->assertStringContainsString('is not a commit this repository has', $run->getErrorOutput());
    }

    /** @return array<string, array{0: list<string>, 1: list<string>}> paths, and the reviews that read each of them */
    public static function whatEachPackIsAbout(): array
    {
        return [
            'the seller order controllers of the first pack' => [
                ['app/Http/Controllers/RestAPI/v2/seller/OrderController.php', 'app/Http/Controllers/RestAPI/v3/seller/OrderController.php'],
                ['R1', 'R6'],
            ],
            'what an embedded customer carries, and a model that carries one' => [
                ['app/Traits/HidesCustomerBalances.php', 'app/Models/Order.php', 'app/Models/User.php', 'app/Models/Chatting.php'], ['R1'],
            ],
            'an order that is worked out again after it was placed' => [
                ['app/Services/OrderEditService.php', 'app/Traits/OrderEditManager.php'], ['R1', 'R6'],
            ],
            'the platform administrator on the server' => [
                ['routes/rest_api/platform_admin.php', 'app/Http/Middleware/EnsureAdminStepUp.php', 'app/Services/Staff/StaffCountryScope.php'],
                ['R2'],
            ],
            'the same interface in the seller app' => [['lib/features/platform_admin/screens/platform_admin_home_screen.dart'], ['R3']],
            'a stage of the hotfix and what puts it on the server' => [
                ['docs/gcc/SECURITY_RELEASE_PLAN.md', 'scripts/deploy/build-overlay.php', 'app/Services/ZenderOtpService.php', '.htaccess',
                    'app/Utils/SharedProductFile.php'],
                ['R4'],
            ],
            'Arabic a person reads, on the server and in an app' => [['resources/lang/sa/new-messages.php', 'assets/language/ar.json'], ['R5']],
            'tax, the money of an order and its papers' => [
                ['Modules/TaxModule/app/Models/OrderTax.php', 'app/Utils/OrderManager.php', 'app/Services/Storefront/StorefrontSellingGate.php'],
                ['R6'],
            ],
            'the money of a market, and the company that sells in it' => [
                ['app/Http/Middleware/ScopeMoneyToMarket.php', 'app/Console/Commands/StorefrontMoneyCommand.php',
                    'app/Services/Storefront/OneSellingCompanyPerOrder.php', 'app/Services/Money/DecimalAmount.php', 'app/Utils/Convert.php'],
                ['R6'],
            ],
            'a seller\'s refund is two reviews' => [['app/Http/Controllers/Vendor/RefundController.php'], ['R1', 'R6']],
            'none of them' => [
                ['resources/lang/en/new-messages.php', 'app/Services/StockPoolService.php', 'app/Services/SalesChannels/ChannelTaxonomyMap.php',
                    'tests/Feature/Seller/PayoutTest.php', 'docs/gcc/STATUS.md'],
                [],
            ],
        ];
    }

    /**
     * @param list<string> $paths
     * @param list<string> $reviews
     */
    #[DataProvider('whatEachPackIsAbout')]
    public function test_the_files_a_pack_is_about_are_read_by_its_review(array $paths, array $reviews): void
    {
        foreach ($paths as $path) {
            $this->assertSame($reviews, array_keys(WhatEachReviewReads::among([$path])), $path);
        }
    }

    public function test_the_code_of_every_pull_request_a_pack_is_about_is_read_by_its_review_or_named_with_a_reason(): void
    {
        $packs = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/' . self::FILES_OF_THE_PACKS), true, flags: JSON_THROW_ON_ERROR);

        foreach (self::NOT_READ_BY_ITS_REVIEW as $review => $reasons) {
            $unread = array_filter(
                array_keys($packs[$review]),
                static fn (string $path): bool => !isset(WhatEachReviewReads::among([$path])[$review]),
            );
            foreach (array_keys($reasons) as $pattern) {
                $this->assertNotSame([], preg_grep($pattern, $unread), "{$review}: '{$pattern}' excuses no file any more");
                $unread = preg_grep($pattern, $unread, PREG_GREP_INVERT);
            }
            $this->assertSame([], array_values($unread), "{$review} does not read these files of its own pack, and no reason is given");

            $pack = (string) file_get_contents(glob(dirname(__DIR__, 3) . "/docs/gcc/reviews/{$review}-*.md")[0]);
            preg_match_all('/github\.com\/fullstackfull\/(\w+)\/pull\/(\d+)/', $pack, $about, PREG_SET_ORDER);
            $asked = array_unique(array_map(static fn (array $link): string => "{$link[1]} {$link[2]}", $about));
            $listed = array_unique(array_merge(...array_values($packs[$review])));
            $this->assertSame([], array_values(array_diff($asked, $listed)), "{$review}: the files of these pull requests are not in the list");
        }
    }

    public function test_every_model_that_hides_a_customers_balance_is_read_by_the_first_review(): void
    {
        $listing = new Process(['git', 'grep', '-lE', '^    use .*HidesCustomerBalances', '--', 'app', 'Modules'], dirname(__DIR__, 3));
        $models = array_filter(explode("\n", $listing->mustRun()->getOutput()));
        $this->assertGreaterThan(5, count($models), 'the models that use the trait were not found, so nothing was held');

        foreach ($models as $model) {
            $this->assertArrayHasKey('R1', WhatEachReviewReads::among([$model]), "{$model} can give the rule up without the review that is about it");
        }
    }

    public function test_every_rule_still_reads_a_file_of_this_repository(): void
    {
        $listing = new Process(['git', 'ls-files', '-z'], dirname(__DIR__, 3));
        $tracked = explode("\0", $listing->mustRun()->getOutput());
        $this->assertGreaterThan(1000, count($tracked), 'the files of the repository were not listed, so nothing was held');

        $reads = static fn (string $pattern): bool => preg_grep($pattern, $tracked) !== [];
        $dead = array_filter(array_merge(...array_values(WhatEachReviewReads::PATHS)), static fn (string $pattern): bool => !$reads($pattern));

        $this->assertSame(
            self::READS_AN_APP,
            array_values($dead),
            'a rule that reads no file lets the work it was written for pass without its review: a path was moved or renamed under it',
        );
    }

    public function test_the_register_of_this_repository_is_read_and_names_nobody(): void
    {
        $register = Register::in(new Repository(dirname(__DIR__, 3)));

        foreach (array_keys(WhatEachReviewReads::PATHS) as $review) {
            $this->assertSame([], $register->reviewersOf($review), "{$review} names a reviewer. Naming one is the owner's act: change this case with "
                . 'the record of the decision that names them');
            $this->assertSame([], $register->outcomesOf($review), "{$review} holds an outcome, and nobody is named to write one");
        }
    }

    public function test_the_check_reads_the_head_of_every_pull_request_and_the_merge_gate_needs_it(): void
    {
        $jobs = Yaml::parseFile(dirname(__DIR__, 3) . '/.github/workflows/ci.yml')['jobs'];
        $job = $jobs['review-gates-touched'];
        $steps = array_column($job['steps'], null, 'run');
        $command = 'php scripts/ci/review-gates-touched.php --base="${{ github.event.pull_request.base.sha }}"';

        $this->assertArrayHasKey($command, $steps, 'no step runs the check against the base of the pull request');
        $this->assertSame("github.event_name == 'pull_request'", $steps[$command]['if']);
        $this->assertSame(
            ['ref' => '${{ github.event.pull_request.head.sha || github.sha }}', 'fetch-depth' => 0],
            $job['steps'][0]['with'],
            'the check reads the head itself, with the history it needs to find what an outcome was about',
        );
        $this->assertArrayNotHasKey('if', $job, 'a documentation-only change can change the register and its packs');
        $this->assertStringNotContainsString('continue-on-error', json_encode($job, JSON_THROW_ON_ERROR));
        $this->assertContains('review-gates-touched', $jobs['every-gate-passed']['needs'], 'from the day it refuses, a merge has to wait for it');
    }

    public function test_the_pull_request_template_asks_for_the_reviews_a_change_touches(): void
    {
        $template = (string) file_get_contents(dirname(__DIR__, 3) . '/.github/PULL_REQUEST_TEMPLATE.md');

        $this->assertSame(1, preg_match('/^## Review gates\n(.*?)^## /ms', $template, $section), 'the template has no section for the review gates');
        $this->assertStringContainsString('docs/gcc/REVIEW_GATES.md', $section[1]);
        $this->assertStringContainsString('| Review it touches | Head that was read | Reviewer and day | Outcome |', $section[1]);
        $this->assertStringContainsString('not by a session or CI', $section[1], 'only the person who read the head writes an outcome');
    }

    private function check(bool $inCi = false): Process
    {
        $run = $this->runInTheRepository(
            ['php', self::SCRIPT, "--root={$this->repository}", "--base={$this->base}"],
            ['GITHUB_ACTIONS' => $inCi ? 'true' : 'false'],
        );
        $run->run();

        return $run;
    }
}
