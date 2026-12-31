<?php

namespace Tests\Unit\Ci;

use Tests\TestCase;

/**
 * A route segment a controller reads as though it were posted input, which is a read that never reaches it.
 *
 * `Route::get('status/{id}/{status}', 'updateStatus')` puts two values in the PATH. `$request->get('status')` is Symfony's
 * `Request::get()` (http-foundation/Request.php:752): the attributes bag, then the query, then the body. Laravel's
 * `Router::substituteBindings` writes route parameters into none of the three -- it sets a route RESOLVER on the request and nothing else
 * (Router.php:795) -- so that read answers the DEFAULT for every request that does not also carry `?status=`. `$request->input()` and
 * `$request->query()` are the same read of the same three places.
 *
 * That was commit dfcd0daf's defect, in `Admin\Promotion\CouponController::updateStatus`: `GET admin/coupon/status/7/1` with no query string
 * disabled coupon 7 while its own URL said enable. It had been there since the screen was written, and the screen is why. The coupon list's
 * switch is a GET form whose action carries the new status in the path AND which submits a checkbox named `status` carrying 1 only when the
 * coupon is being turned on, so for every real click the path and the query agreed and the right value was written -- by the query. Only a
 * hand-typed or copied URL showed it. The id read in the same line, `$request['id']`, worked all along, by a different mechanism:
 * `Request::offsetGet` goes through `__get`, whose `Arr::get($this->all(), $key, fn () => $this->route($key))` does fall back to the route
 * parameters (Request.php:794, 839).
 *
 * Nothing in the tree asked whether any other controller made the same mistake, so `docs/gcc/tools/which_route_segments_are_read_as_input.php`
 * does: it resolves every parameter-carrying route to the controller file that handles it, then reports every
 * `$request->get|input|query|post('K')`, `request()->...`, `request('K')` and `$request->all()['K']` in that file whose `K` is a segment name
 * THAT METHOD'S OWN route declares.
 *
 * Resolving the controller is the whole of the census's precision, and both halves of that were measured. A first run that mapped the handler
 * METHOD NAME to segments, without asking which class the route pointed at, reported 31 rows for this repository: `updateStatus` is declared
 * on twenty routes here, so unioning their segments made a `status` read in any of the twenty look like a hit. And an import pattern that
 * required the statement to end right after the class name missed `use X\Y\ChatController as VendorChatController;`, which silently dropped
 * eight of `routes/rest_api/v2/api.php`'s parameter-carrying routes out of the census altogether.
 *
 * Every `read` line the census prints is in the register below with the reason it is not a defect, and a line in neither the census nor the
 * register fails this test. That is the point: this mistake is invisible on the screen that makes it, so the only thing that keeps the family
 * closed is a mechanical answer compared with a written one.
 */
class EveryRouteSegmentReadAsInputIsAccountedForTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/which_route_segments_are_read_as_input.php';

    /**
     * Every row the census reports, with the reason reading the code gives.
     *
     * Both rows are the same correct shape, and it is worth stating because it is the shape the census cannot tell from the defect.
     * `index(?Request $request = null, ?string $type = null)` receives `{section}` POSITIONALLY as `$type` -- Laravel hands route parameters
     * to a method's non-injected parameters in order -- and both methods then write `$section = $type ?: <the query>`. So the segment is read
     * FIRST and the query is the fallback for the SIBLING route that carries no segment at all (`GET admin/analytics`, `GET admin/developer`).
     * Take the `$type ?:` away and the screens break the way the coupon switch did.
     *
     * @var list<array{file: string, method: string, segment: string, call: string, why: string}>
     */
    private const ACCOUNTED_FOR = [
        [
            'file' => 'app/Http/Controllers/Admin/Telemetry/AnalyticsController.php',
            'method' => 'index',
            'segment' => 'section',
            'call' => '$request->query(\'section\')',
            'why' => 'the segment arrives positionally as $type and is preferred (`$section = $type ?: ...`); this query read is the fallback '
                . 'for `GET admin/analytics`, the sibling route that carries no {section}. The signature cannot be changed to name the '
                . 'parameter better: BaseController declares ControllerInterface\'s `?Request, ?string $type` and PHP checks compatibility at '
                . 'class load, so a nicer name is a fatal error on every admin page -- which the method\'s own docblock records.',
        ],
        [
            'file' => 'app/Http/Controllers/Admin/Telemetry/DeveloperPortalController.php',
            'method' => 'index',
            'segment' => 'section',
            'call' => '$request->query(\'section\')',
            'why' => 'the same shape and the same reason as Analytics above: `$section = $type ?: $this->stringOr($request->query(\'section\'), '
                . '\'overview\')` reads the segment first and falls back to the query for `GET admin/developer`, which carries no {section}.',
        ],
    ];

    /**
     * The parameter-carrying routes handled by a closure, which have no controller to read.
     *
     * Both are the auction time form, GET and POST of one URI, which is why the census prints the verb: without it the two rows were
     * identical and the count said two while one was shown.
     *
     * @var array<string, list<string>>
     */
    private const HANDLED_BY_A_CLOSURE = [
        'routes/admin/routes.php' => [
            'GET auction-time/{auction_id}',
            'POST auction-time/{auction_id}',
        ],
    ];

    /** Below this, the parser has stopped resolving routes rather than the repository having lost them. Measured: 504 on 2026-12-17. */
    private const AT_LEAST_THIS_MANY_PAIRS = 400;

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = sys_get_temp_dir() . '/gcc-route-segments-' . getmypid();
        $this->removeSandbox();
    }

    protected function tearDown(): void
    {
        $this->removeSandbox();

        parent::tearDown();
    }

    public function test_the_census_answers_the_register_and_nothing_else(): void
    {
        $reported = array_values(array_filter($this->askTheCensus(), static fn (string $row): bool => str_starts_with($row, 'read')));
        $registered = [];

        foreach (self::ACCOUNTED_FOR as $entry) {
            $registered[] = implode("\t", ['read', $entry['file'], $entry['method'], $entry['segment'], $entry['call']]);
        }

        sort($registered);

        $this->assertSame(
            $registered,
            $reported,
            "The census and this register disagree.\n\nReported and not accounted for (read the method: does it take the segment as a "
            . "parameter, or does it use the default for every request that does not carry the query?):\n  "
            . implode("\n  ", array_diff($reported, $registered))
            . "\n\nAccounted for and no longer reported (the read was fixed, moved or renamed: take the entry out):\n  "
            . implode("\n  ", array_diff($registered, $reported)),
        );
    }

    public function test_no_parameter_carrying_route_is_a_blind_spot(): void
    {
        $rows = $this->askTheCensus();

        $unresolved = array_values(array_filter($rows, static fn (string $row): bool => str_starts_with($row, 'unresolved')));

        $this->assertSame(
            [],
            $unresolved,
            "A route carries a {segment} and the census cannot name the controller that handles it, so that controller is not read at all.\n"
            . "Teach the tool the route idiom rather than leaving the hole:\n  " . implode("\n  ", $unresolved),
        );

        $closures = [];

        foreach (self::HANDLED_BY_A_CLOSURE as $file => $routes) {
            foreach ($routes as $route) {
                $closures[] = "closure\t" . $file . "\t" . $route;
            }
        }

        sort($closures);

        $this->assertSame(
            $closures,
            array_values(array_filter($rows, static fn (string $row): bool => str_starts_with($row, 'closure'))),
            'the closure routes the census finds are not the ones this test knows about: a new one needs reading by hand, because a closure '
            . 'has no controller file for the census to look in',
        );
    }

    public function test_the_census_resolves_the_whole_route_table(): void
    {
        $this->assertGreaterThan(
            self::AT_LEAST_THIS_MANY_PAIRS,
            $this->pairsTheCensusFound(),
            'the census resolved far fewer (controller, method) pairs than this repository has, which means its route parser has stopped '
            . 'reading an idiom rather than the routes having gone away -- and a census that resolves nothing reports nothing',
        );
    }

    public function test_every_file_in_the_register_is_still_in_the_tree(): void
    {
        $gone = [];

        foreach (self::ACCOUNTED_FOR as $entry) {
            if (!is_file($this->repositoryRoot() . '/' . $entry['file'])) {
                $gone[] = $entry['file'];
            }
        }

        $this->assertSame([], $gone, "A register entry names a file that is not there:\n  " . implode("\n  ", $gone));
    }

    public function test_every_reason_says_something(): void
    {
        foreach (self::ACCOUNTED_FOR as $entry) {
            $this->assertGreaterThan(
                30,
                strlen($entry['why']),
                $entry['file'] . "'s " . $entry['method'] . '() is accounted for by a reason too short to be one',
            );
        }
    }

    public function test_the_census_still_finds_a_segment_read_as_input(): void
    {
        $this->write('routes/web.php', <<<'PHP'
        <?php

        use App\Http\Controllers\PlantedController;

        Route::controller(PlantedController::class)->group(function () {
            Route::get('status/{id}/{status}', 'updateStatus')->name('status');
        });
        PHP);

        $this->write('app/Http/Controllers/PlantedController.php', <<<'PHP'
        <?php

        class PlantedController
        {
            public function updateStatus(Request $request)
            {
                $this->couponRepo->update(id: $request['id'], data: ['status' => $request->get('status', 0)]);
            }
        }
        PHP);

        $this->assertSame(
            ["read\tapp/Http/Controllers/PlantedController.php\tupdateStatus\tstatus\t\$request->get('status')"],
            $this->askTheCensus(tree: $this->sandbox),
            'the census did not report dfcd0daf\'s own defect, planted verbatim, so its silence over the real tree proves nothing. The `id` '
            . 'read in the same line is correctly absent: $request[\'id\'] does reach the route parameter.',
        );
    }

    public function test_the_census_does_not_report_a_method_that_takes_its_segment(): void
    {
        $this->write('routes/web.php', <<<'PHP'
        <?php

        use App\Http\Controllers\FixedController;

        Route::controller(FixedController::class)->group(function () {
            Route::get('status/{id}/{status}', 'updateStatus')->where('status', '0|1')->name('status');
        });
        PHP);

        $this->write('app/Http/Controllers/FixedController.php', <<<'PHP'
        <?php

        class FixedController
        {
            public function updateStatus(Request $request, string|int $id, string|int $status)
            {
                $this->couponRepo->update(id: $id, data: ['status' => $status]);
            }
        }
        PHP);

        $this->assertSame(
            [],
            $this->askTheCensus(tree: $this->sandbox),
            'the census reported a method that takes its own segments as parameters, which would make its answer over the real tree a list '
            . 'of fixes rather than a list of questions',
        );
    }

    public function test_the_census_follows_an_aliased_import(): void
    {
        $this->write('routes/web.php', <<<'PHP'
        <?php

        use App\Http\Controllers\ChatController as VendorChatController;

        Route::controller(VendorChatController::class)->group(function () {
            Route::get('list/{type}', 'list');
        });
        PHP);

        $this->write('app/Http/Controllers/ChatController.php', <<<'PHP'
        <?php

        class ChatController
        {
            public function list(Request $request)
            {
                return $this->chats($request->input('type'));
            }
        }
        PHP);

        $this->assertSame(
            ["read\tapp/Http/Controllers/ChatController.php\tlist\ttype\t\$request->input('type')"],
            $this->askTheCensus(tree: $this->sandbox),
            'an aliased import put the controller out of the census\'s reach, which is the defect that once dropped eight of '
            . 'routes/rest_api/v2/api.php\'s parameter-carrying routes without saying so',
        );
    }

    public function test_a_group_that_names_its_controller_later_in_the_chain_is_read(): void
    {
        $this->write('routes/web.php', <<<'PHP'
        <?php

        use App\Http\Controllers\LetterController;

        Route::prefix('letters')->as('letters.')->middleware('module:marketing')->controller(LetterController::class)->group(function () {
            Route::get('/{kind}/letter', 'letter')->name('letter');
        });
        PHP);

        $this->write('app/Http/Controllers/LetterController.php', <<<'PHP'
        <?php

        class LetterController
        {
            public function letter(Request $request)
            {
                return $request->input('kind');
            }
        }
        PHP);

        $this->assertSame(
            ["read\tapp/Http/Controllers/LetterController.php\tletter\tkind\t\$request->input('kind')"],
            $this->askTheCensus(tree: $this->sandbox),
        );
    }

    public function test_a_controller_the_census_cannot_name_is_reported_as_a_blind_spot(): void
    {
        $this->write('routes/web.php', <<<'PHP'
        <?php

        Route::get('thing/{code}', [SomethingNobodyImported::class, 'show']);
        PHP);

        $this->assertSame(
            ["unresolved\troutes/web.php\tGET [SomethingNobodyImported::class, 'show']"],
            $this->askTheCensus(tree: $this->sandbox),
            'a route whose controller the census cannot find was passed over in silence instead of reported, so the zero this test asserts '
            . 'over the real tree would mean nothing',
        );
    }

    /** @return list<string> the tab-separated rows the census reports, sorted */
    private function askTheCensus(?string $tree = null): array
    {
        $output = $this->runTheCensus($tree);

        $rows = array_values(array_filter($output, static fn (string $line): bool => str_contains($line, "\t")));
        sort($rows);

        return $rows;
    }

    private function pairsTheCensusFound(): int
    {
        foreach ($this->runTheCensus() as $line) {
            if (preg_match('/(\d+) \(controller, method\) pairs/', $line, $matched)) {
                return (int) $matched[1];
            }
        }

        $this->fail('the census printed no count line, so it did not finish');
    }

    /** @return list<string> */
    private function runTheCensus(?string $tree = null): array
    {
        $command = sprintf(
            'cd %s && TREE=%s %s %s 2>&1',
            escapeshellarg($this->repositoryRoot()),
            escapeshellarg($tree ?? $this->repositoryRoot()),
            escapeshellarg(PHP_BINARY),
            escapeshellarg(self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(0, $status, "the census did not run:\n" . implode("\n", $output));

        return $output;
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function write(string $relative, string $contents): void
    {
        $path = $this->sandbox . '/' . $relative;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $contents);
    }

    private function removeSandbox(): void
    {
        if (!is_dir($this->sandbox)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->sandbox, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        ) as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->sandbox);
    }
}
