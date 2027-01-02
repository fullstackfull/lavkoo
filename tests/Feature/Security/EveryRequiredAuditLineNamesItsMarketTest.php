<?php

namespace Tests\Feature\Security;

use App\Services\AuditLogger;
use App\Services\Storefront\StorefrontLifecycle;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\TestCase;

/**
 * What a REQUIRED audit line says about where it happened and who could have done it (G-14, fourth criterion).
 *
 * The criterion asks that every sensitive action write a line with "actor, country scope and before and after", and that the action fail if
 * the line cannot be written. The failing half was built: an action marks the trail fail-closed and its change is taken back when the line
 * cannot be written. The COUNTRY half was not, and for a reason that looked like a decision rather than a gap: a panel request is bound to
 * no storefront on purpose -- an administrator sees every country -- so `AuditLogger` names no market on a panel line, which is right where
 * the action is about the platform and wrong where the action is about one market.
 *
 * Two things were missing, and each was measured before it was changed.
 *
 * **The market of the data.** Six markets share one trail. A switch of the Kuwait storefront, a review of its legal texts and a copy of a
 * product into it were each filed under NO market, so the one column a reader narrows six markets by was empty on exactly the lines a
 * reader goes to the trail to find. The market was in the caller's hand every time -- a method argument, a column of the row, the target of
 * the copy -- so nothing had to be guessed. The lines about several markets at once, or about none, are listed here with the reason, so that
 * a line filed under no market is a decision and not an omission.
 *
 * **The scope of the asker.** The platform had two ways of saying "this line is required" and they wrote two different lines.
 * `whileLinesAreRequired()` put the asker's countries on the line, which is what answers "could this employee have done this".
 * `recordOrFail()` -- the way every storefront decision, product copy, scope grant and channel action asks -- threw if the line failed but
 * recorded no scope. `recordOrFail()` now asks through the same mark, so the two kinds of required line are one line.
 *
 * Nothing here changes an ordinary line: `record()` outside the mark is untouched, and a host that has not migrated the two market columns
 * writes exactly what it writes today, which the last case pins.
 */
class EveryRequiredAuditLineNamesItsMarketTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsStaffScopeWorld;
    use BuildsStorefrontLegalDocuments;

    private const PERSON = 'The head of the Kuwait market';

    private const REASON = 'Decision of the launch meeting';

    private const REFERENCE = 'Minutes of the launch meeting, 2026-11-17';

    /** An employee who holds Kuwait, and nothing else. */
    private const KUWAIT_EMPLOYEE = 2;

    private const MARKET_COLUMNS_MIGRATION = '2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php';

    /**
     * The required lines that name no market, with why. **A line is listed here because its action is not about one market, never because
     * naming one would have been work.**
     *
     * A scope grant, a revoke and a change of the role a set of countries names are about a SET of countries -- that is what a scope IS --
     * and `storefront_country` holds one, so the countries are in the line's `before` and `after` where a reader can see all of them. The emptying of a table is the platform's own
     * maintenance and belongs to no market. A channel attention action is taken on a row that names a channel account and an operation; the
     * market that operation belongs to is not in hand at that seam, and filing it under the wrong one would be worse than filing it under
     * none. A setting that asks for a second person is one policy of the whole platform, so switching it off on the server is about no one market.
     *
     * The people of the shop belong to no market: a page, a link, a list, a member, an application and the settings of all of them are the same in every
     * country, and a list may hold goods of several. The coupon one of them is given is of one market, and its line names it. The accounts that were closed
     * before anything of theirs was cleared are customers, who belong to no market either.
     *
     * @var array<string, int>
     */
    private const LINES_WITH_NO_ONE_MARKET = [
        'app/Http/Controllers/Admin/Settings/DatabaseSettingController.php' => 1,
        'app/Services/Approvals/SecondApproverRelease.php' => 1,
        'app/Services/Privacy/FormerlyClosedAccounts.php' => 1,
        'app/Services/Profiles/Carry/BringSettingsIn.php' => 2,
        'app/Services/Profiles/Credit/ProfileLinks.php' => 2,
        'app/Services/Profiles/Members/MemberAccounts.php' => 1,
        'app/Services/Profiles/Members/MemberApproval.php' => 2,
        'app/Services/Profiles/Members/MemberDraft.php' => 1,
        'app/Services/Profiles/Members/PageApplications.php' => 1,
        'app/Services/Profiles/ProfileGoods.php' => 2,
        'app/Services/Profiles/ProfileWriter.php' => 1,
        'app/Services/SalesChannels/Attention/AttentionActions.php' => 1,
        'app/Services/Staff/StaffCountryAssignments.php' => 4,
        'app/Services/ProductCards/OrderOfOffers.php' => 1,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // The order is the point: the decision tables build `audit_logs` in the shape the installation dump gives it, and the staff trail
        // migrations then add the two market columns to it, which is the sequence a real host goes through.
        $this->buildStorefrontLegalDocumentsTable();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_lifecycle_');
        $this->buildStaffAdminTables();
        // Scopes are only ENFORCED where there is something to narrow BY -- the scope table and the catalogue's market column -- so the
        // catalogue tables are built here, or every employee would read as unrestricted and the scope on the line would prove nothing.
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::KUWAIT_EMPLOYEE, countries: ['KW']);

        DB::table('audit_logs')->delete();
        DB::table('business_settings')->where('type', 'like', 'storefront_lifecycle_%')->delete();
        clearWebConfigCacheKeys();

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
    }

    protected function tearDown(): void
    {
        AuditLogger::forget();

        parent::tearDown();
    }

    /** @return array<string, string> the source of every PHP file of the application, by its path from the root */
    private function sources(): array
    {
        $sources = [];

        foreach (['app', 'Modules'] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    $sources[str_replace(base_path() . '/', '', $file->getPathname())] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        return $sources;
    }

    /**
     * Every call of `recordOrFail()`, with the text of its arguments. Tokens rather than a regular expression, so that the word in a
     * docblock or in a string is not a call.
     *
     * @return list<array{file: string, arguments: string}>
     */
    private function callsThatRequireTheirLine(): array
    {
        $calls = [];

        foreach ($this->sources() as $file => $source) {
            if (!str_contains($source, 'recordOrFail')) {
                continue;
            }

            $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->isIgnorable()));

            foreach ($tokens as $index => $token) {
                $isCall = $token->is(T_STRING) && $token->text === 'recordOrFail'
                    && ($tokens[$index + 1]->text ?? '') === '('
                    && !($tokens[$index - 1] ?? null)?->is(T_FUNCTION);

                if ($isCall) {
                    $calls[] = ['file' => $file, 'arguments' => $this->argumentsAfter(tokens: $tokens, open: $index + 1)];
                }
            }
        }

        return $calls;
    }

    /** @param list<PhpToken> $tokens */
    private function argumentsAfter(array $tokens, int $open): string
    {
        $depth = 0;
        $text = '';

        for ($index = $open; $index < count($tokens); $index++) {
            $depth += $tokens[$index]->text === '(' ? 1 : ($tokens[$index]->text === ')' ? -1 : 0);
            $text .= $tokens[$index]->text . ' ';

            if ($depth === 0) {
                return $text;
            }
        }

        return $text;
    }

    public function test_every_required_line_names_the_market_of_its_data_or_is_listed_with_the_reason_it_cannot(): void
    {
        $namingTheirMarket = [];
        $namingNoMarket = [];

        foreach ($this->callsThatRequireTheirLine() as $call) {
            // `\bcountry\s*:` and not `country:`: the argument text is tokens joined with spaces, so a named argument reads `country : $x`.
            if (preg_match('/\bcountry\s*:/', $call['arguments']) === 1) {
                $namingTheirMarket[$call['file']] = ($namingTheirMarket[$call['file']] ?? 0) + 1;
            } else {
                $namingNoMarket[$call['file']] = ($namingNoMarket[$call['file']] ?? 0) + 1;
            }
        }

        ksort($namingNoMarket);
        $expected = self::LINES_WITH_NO_ONE_MARKET;
        ksort($expected);

        $this->assertNotSame([], $namingTheirMarket, 'the census found no required line at all, so it is measuring nothing');
        $this->assertSame($expected, $namingNoMarket, 'a required line that names no market has to be listed with the reason its action is about none');
    }

    /**
     * The line of this action, asked for by name.
     *
     * Writing a storefront decision writes TWO lines, which is the platform working as built: the setting is a model the trail already
     * watches, so `AuditedBuilder` records `settings.business_created` for the row, and the service records what the change MEANT. The
     * second is the one this test is about.
     *
     * @return array<string, mixed>
     */
    private function theLineOf(string $action): array
    {
        return (array) DB::table('audit_logs')->where('action', $action)->sole();
    }

    private function lifecycle(): StorefrontLifecycle
    {
        return app(StorefrontLifecycle::class);
    }

    /** What a storefront needs before a person may switch it, without the switch that is under test. */
    private function meetThePrerequisitesOfKuwait(): void
    {
        $this->publishRequiredLegalDocuments(country: 'KW', activated: false);
        $this->approveNoTaxFor('KW');
        DB::table('audit_logs')->delete();
    }

    public function test_switching_a_market_is_filed_under_the_market_that_was_switched(): void
    {
        $this->meetThePrerequisitesOfKuwait();

        $this->lifecycle()->markReady(country: 'KW', by: self::PERSON, reason: self::REASON);

        $line = $this->theLineOf('storefront.lifecycle.ready');
        $this->assertSame('KW', $line['storefront_country'], 'a switch of one market is that market\'s line, not the platform\'s');
        $this->assertSame('storefront', $line['subject_type']);
        $this->assertSame('KW', $line['subject_id']);
    }

    public function test_every_further_switch_of_that_market_is_filed_under_it_too(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->lifecycle()->markReady(country: 'KW', by: self::PERSON, reason: self::REASON);
        $this->lifecycle()->activate(country: 'KW', by: self::PERSON, reference: self::REFERENCE, reason: self::REASON);
        DB::table('audit_logs')->delete();

        $this->lifecycle()->pause(country: 'KW', mode: StorefrontLifecycle::MAINTENANCE, by: self::PERSON, reason: self::REASON);

        $this->assertSame('KW', $this->theLineOf('storefront.lifecycle.paused')['storefront_country'], 'a pause is a switch of the same market');
    }

    public function test_a_required_line_carries_the_countries_the_employee_who_asked_for_it_holds(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->signInAsStaff(self::KUWAIT_EMPLOYEE);

        $this->lifecycle()->markReady(country: 'KW', by: self::PERSON, reason: self::REASON);

        $context = json_decode((string) $this->theLineOf('storefront.lifecycle.ready')['context'], true);
        $this->assertSame(['KW'], $context['asker_scope'] ?? null, 'a required line answers which countries its asker could act in');
    }

    public function test_a_required_line_of_an_employee_who_holds_no_country_says_unrestricted_rather_than_leaving_the_key_out(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->signInAsStaff(6);

        $this->lifecycle()->markReady(country: 'KW', by: self::PERSON, reason: self::REASON);

        $context = json_decode((string) $this->theLineOf('storefront.lifecycle.ready')['context'], true);
        $this->assertSame(['unrestricted'], $context['asker_scope'] ?? null, 'a reader cannot tell a missing key from an unrestricted account');
    }

    /** The context the caller wrote is kept as it was: the scope is added to it, not put in its place. */
    public function test_the_scope_is_added_to_what_the_caller_recorded_and_replaces_none_of_it(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        $this->signInAsStaff(self::KUWAIT_EMPLOYEE);

        $this->lifecycle()->markReady(country: 'KW', by: self::PERSON, reason: self::REASON);

        $context = json_decode((string) $this->theLineOf('storefront.lifecycle.ready')['context'], true);
        $this->assertSame(self::REASON, $context['reason'] ?? null);
        $this->assertSame(self::PERSON, $context['by'] ?? null);
        $this->assertSame(StorefrontLifecycle::READY, $context['to'] ?? null);
    }

    /** An ordinary line is not a required one: nothing was added to the lines the platform has always written. */
    public function test_a_line_that_is_not_required_gains_no_scope_and_names_no_market_of_its_own(): void
    {
        $this->signInAsStaff(self::KUWAIT_EMPLOYEE);

        app(AuditLogger::class)->record(action: 'test.ordinary_line', context: ['what' => 'a line the platform does not require']);

        $line = $this->theLineOf('test.ordinary_line');
        $this->assertSame(['what' => 'a line the platform does not require'], json_decode((string) $line['context'], true));
        $this->assertNull($line['storefront_country'], 'a panel action about no market is filed under none, as it always was');
    }

    /** Before the migration there are no columns to fill, and a required line is written exactly as it is today. */
    public function test_with_the_market_columns_absent_a_required_line_is_written_as_it_is_today(): void
    {
        $this->meetThePrerequisitesOfKuwait();
        // The migration's own `down()`, not a hand-written drop: it takes the market index with the column, which SQLite requires, and it
        // refuses while any line names a market -- so the trail is cleared first, which is what a host that had never written one looks like.
        DB::table('audit_logs')->delete();
        (require database_path('migrations/' . self::MARKET_COLUMNS_MIGRATION))->down();
        AuditLogger::forget();
        $this->assertFalse(Schema::hasColumn('audit_logs', 'storefront_country'), 'the pre-migration world');

        $this->lifecycle()->markReady(country: 'KW', by: self::PERSON, reason: self::REASON);

        $line = $this->theLineOf('storefront.lifecycle.ready');
        $this->assertArrayNotHasKey('storefront_country', $line);
    }
}
