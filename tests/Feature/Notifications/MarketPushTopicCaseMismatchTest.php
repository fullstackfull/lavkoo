<?php

namespace Tests\Feature\Notifications;

use App\Services\Storefront\StorefrontPushTopics;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * **THE MISMATCH THIS FILE IS NAMED FOR WAS REPAIRED ON 2026-12-04, AND THIS FILE NOW PINS THE AGREEMENT.** The name is kept because six
 * documents and tracker cards cite it; what it guards has changed from an inequality to an equality.
 *
 * What it was: the server published a market's push to `sixvalley_KW` and the customer app subscribed to `sixvalley_kw`. An FCM topic
 * name is matched against `[a-zA-Z0-9-_.~%]+`, which admits both spellings, and nothing folds the case, so a Kuwaiti broadcast was
 * accepted by the gateway, delivered to a topic with no subscribers, and reported as sent -- a failure that looks exactly like a success.
 * Neither side noticed because each repository pinned its OWN spelling: `BroadcastMarketTest` the server's upper case, the customer app's
 * "Kuwait hears Kuwait" the app's lower case, both green for ever and apart.
 *
 * **Which side moved, and why not the one the document recommended.** `docs/gcc/OPEN-PUSH-TOPIC-CASE-MISMATCH.md` recommended lower-casing
 * `StorefrontPushTopics::ofMarket()` and called it one line. It is not. `ofMarket()` serves THREE families, and two of the three pairs
 * agree today in upper case:
 *
 *   - `maintenance_mode_start_vendor_XX`: this server publishes `..._KW`, and the SELLER app subscribes to `..._KW`, because
 *     `SellerPushTopics.maintenanceOf()` appends `MarketScope.countryCode`, which is `'SA'`. Pinned on both sides -- here in
 *     `StorefrontMaintenancePushTest`, there in `seller_push_topics_test.dart`. **Lower-casing `ofMarket()` would have broken it.**
 *   - `maintenance_mode_start_user_app_XX`: **BOTH HALVES WERE MISSING, AND BOTH WERE BUILT LATER THE SAME DAY.** An earlier version of
 *     this comment, and `docs/gcc/OPEN-PUSH-TOPIC-CASE-MISMATCH.md` with it, said it was "published here"; it was not --
 *     `StorefrontPushTopics::customerMaintenance()` had no caller in `app`, `Modules`, `routes` or `config`, measured that morning, and
 *     `StorefrontLifecycle` published the SELLER market topic only, so a Kuwaiti customer's shop closed silently. The lifecycle now tells
 *     both audiences on the same edge (`StorefrontMaintenancePushTest`), and the customer app subscribes to this name on
 *     `origin/gcc/r13-customer-market-maintenance` (`lavkooapp` pull request 27). Neither half is on either released line, which is
 *     claims 4 to 6 of the cross-repo case below.
 *   - `sixvalley_XX`: the one that disagreed.
 *
 * The suffix is an ISO 3166 code, upper case everywhere else the platform writes one -- this `strtoupper`, the seller app's
 * `MarketScope.countryCode`, and the customer app's own `StorefrontCountry.code`, which `tryParse` trims and upper-cases whatever the
 * server answered in. So the app's `.toLowerCase()` was the single deviation, and it is what moved, in `lavkooapp` PR 23.
 *
 * Still latent on both sides: `gcc.storefronts.enabled` ships off, so no market topic is published or subscribed today. That is why the
 * repair cost no migration in either direction, and it is part of what is pinned below.
 *
 * **AND THE REPAIR IS ON A BRANCH, WHICH THIS FILE USED TO HIDE FROM ITSELF.** `lavkooapp` pull request 23 is NOT merged: the one-line
 * change is on `origin/gcc/r13-customer-topic-case` alone, and `origin/main`, `origin/gcc/development` and `origin/gcc/integration` all
 * still build the suffix with `.toLowerCase()` (measured 2026-12-04 by `git show <ref>:lib/push_notification/storefront_topics.dart` on
 * each). Nor does merging PR 23 end it: its base is `gcc/r12-customer-app`, a development branch, so the released line changes only when
 * that chain reaches `main` -- which is the owner's, not this session's. The cross-repo case below USED to read the sibling checkout's WORKING TREE, so its verdict was an accident of which branch that
 * clone happened to be on: it was written while the clone sat on the repair branch and was green, and it turned red -- with no change in
 * either repository -- the moment another task checked that clone out on `gcc/r13-customer-server-refusal-text`. A guard whose answer
 * depends on a neighbour's current branch is the same "both repositories green and apart" failure described above, one level up, so the
 * app half is now read from NAMED REFS and the working tree is only checked for a rule nobody has seen before.
 */
class MarketPushTopicCaseMismatchTest extends TestCase
{
    /**
     * What the customer app subscribes to **on the branch that carries the repair**, read from its source rather than remembered:
     * `lavkooapp/lib/push_notification/storefront_topics.dart` builds `'${AppConstants.topic}_${storefront.code.trim().toUpperCase()}'`.
     *
     * It is NOT what the app's released line subscribes to. That still lower-cases, and the case below says so.
     */
    private const WHAT_THE_APP_SUBSCRIBES_TO = 'sixvalley_KW';

    /** The two rules the app has ever used to build the suffix. A third spelling is a new deviation and reddens the case below. */
    private const THE_RULES_THE_APP_HAS_USED = ['toUpperCase', 'toLowerCase'];

    /** The ref whose answer decides whether this platform's markets work: the app's released line. */
    private const THE_APPS_RELEASED_LINE = 'origin/main';

    /** Where the one-line repair lives, which is `lavkooapp` pull request 23, and it is not merged. */
    private const THE_BRANCH_THE_REPAIR_IS_ON = 'origin/gcc/r13-customer-topic-case';

    /**
     * Where the customer half of the market MAINTENANCE pair lives, which is `lavkooapp` pull request 27, and it is not merged either.
     *
     * It is stacked on {@see THE_BRANCH_THE_REPAIR_IS_ON} deliberately, so that both families take their market suffix from one shared
     * `_suffix()` in the app rather than from two copies of one rule -- which is how the case mismatch this file is named for arose.
     */
    private const THE_BRANCH_THE_CUSTOMER_MAINTENANCE_HALF_IS_ON = 'origin/gcc/r13-customer-market-maintenance';

    /** What a ref answers for the customer maintenance builder. */
    private const NO_MAINTENANCE_BUILDER = 'none: this ref has no builder for a market maintenance topic';

    private const THE_PLATFORM_TOPIC_AND_THE_SHARED_SUFFIX = 'the platform-wide maintenance topic and the shared market suffix';

    private const AN_UNKNOWN_MAINTENANCE_BUILDER = 'a builder this file has not seen';

    private const THE_APPS_CLONE = '/lavkooapp';

    private const THE_APPS_TOPIC_BUILDER = 'lib/push_notification/storefront_topics.dart';

    protected function setUp(): void
    {
        parent::setUp();
        config(['gcc.storefronts.enabled' => true]);
    }

    public function test_the_server_publishes_every_markets_topic_in_upper_case(): void
    {
        $this->assertSame('sixvalley_KW', StorefrontPushTopics::customerMarketing('kw'));
        $this->assertSame('sixvalley_KW', StorefrontPushTopics::customerMarketing('KW'));
        $this->assertSame('maintenance_mode_start_user_app_KW', StorefrontPushTopics::customerMaintenance('kw'));
        $this->assertSame('maintenance_mode_start_vendor_KW', StorefrontPushTopics::sellerMaintenance('kw'));
    }

    public function test_this_server_names_the_topic_the_repair_branch_of_the_app_subscribes_to(): void
    {
        $this->assertSame(
            self::WHAT_THE_APP_SUBSCRIBES_TO,
            StorefrontPushTopics::customerMarketing('KW'),
            'The server and the customer app must name the SAME market topic. If this is red, one side has moved again: read '
            . 'docs/gcc/OPEN-PUSH-TOPIC-CASE-MISMATCH.md, and do not simply change the constant above to match -- a disagreement here '
            . 'means a market broadcast reaches nobody and nothing reports it.',
        );
    }

    /**
     * The seller pair is asserted here as well, beside the one that broke, because it is the reason the repair went to the app: a reader
     * who lower-cases `ofMarket()` to "finish the job" reddens this.
     */
    public function test_the_seller_pair_agrees_in_the_same_case_and_lower_casing_the_builder_would_break_it(): void
    {
        $this->assertSame('maintenance_mode_start_vendor_KW', StorefrontPushTopics::sellerMaintenance('KW'));
        $this->assertSame(
            'maintenance_mode_start_vendor_KW',
            StorefrontPushTopics::sellerMaintenance(' kw '),
            'the seller app subscribes to the upper-case form (seller_push_topics_test.dart), so the server must publish it',
        );
    }

    public function test_a_code_that_is_not_a_market_gets_no_topic_at_all(): void
    {
        $this->assertNull(StorefrontPushTopics::customerMarketing('KWT'), 'a typo must not become a topic nothing publishes to');
        $this->assertNull(StorefrontPushTopics::customerMarketing(''));
        $this->assertNull(StorefrontPushTopics::customerMarketing(null));
    }

    public function test_no_market_topic_exists_while_storefronts_are_off(): void
    {
        config(['gcc.storefronts.enabled' => false]);

        $this->assertNull(StorefrontPushTopics::customerMarketing('KW'), 'nothing is published while the flag is off: that is part of what is pinned');
        $this->assertNull(StorefrontPushTopics::sellerMaintenance('KW'));
    }

    /**
     * The app's half, read from NAMED REFS of its clone -- all three claims in one case, deliberately.
     *
     * One case rather than six because it can only run where the app is checked out beside this repository, which is not CI, and six
     * cases would turn one documented skip into six. `i:234`, `m:513` and `m:902` each cite run 723's "347 tests, one skip, and it is
     * this class's own documented one" as their evidence, so the count of skips this class contributes is load-bearing for other rows.
     * Claims 4 to 6, about the market MAINTENANCE pair, were added on 2026-12-04 for the same reason and in the same case.
     */
    public function test_the_app_half_is_read_from_named_refs_rather_than_from_whichever_branch_sits_beside_this_one(): void
    {
        $clone = $this->theAppsCloneBesideThisRepository();

        if ($clone === null) {
            $this->markTestSkipped('the customer app is not checked out beside this repository, so its half is read from its source only where it is present (in CI it is not)');
        }

        $onTheRepairBranch = $this->theRuleOn(clone: $clone, ref: self::THE_BRANCH_THE_REPAIR_IS_ON);
        $onTheReleasedLine = $this->theRuleOn(clone: $clone, ref: self::THE_APPS_RELEASED_LINE);
        $onTheMaintenanceBranch = $this->theRuleOn(clone: $clone, ref: self::THE_BRANCH_THE_CUSTOMER_MAINTENANCE_HALF_IS_ON);

        if ($onTheRepairBranch === null || $onTheReleasedLine === null || $onTheMaintenanceBranch === null) {
            $this->markTestSkipped('the app clone beside this one cannot answer for all three of ' . self::THE_APPS_RELEASED_LINE . ', '
                . self::THE_BRANCH_THE_REPAIR_IS_ON . ' and ' . self::THE_BRANCH_THE_CUSTOMER_MAINTENANCE_HALF_IS_ON
                . ' (a shallow clone, or the refs are not fetched), and a ref that cannot be read is not evidence');
        }

        // 1. The repair exists, on the branch it was made on, and it is the rule this server's constant above describes.
        $this->assertSame('toUpperCase', $onTheRepairBranch,
            self::THE_BRANCH_THE_REPAIR_IS_ON . ' no longer upper-cases the market code, so WHAT_THE_APP_SUBSCRIBES_TO above is out of date');

        // 2. And the app's RELEASED line has taken it, so the two sides agree IN THE PRODUCT and not only on a draft.
        //
        // **INVERTED on 2026-12-06, which is this case doing what its own text told the next reader to do.** It used to assert
        // `toLowerCase` on `origin/main` on purpose, so that nobody read "the two sides agree" as a fact about the app while the repair
        // sat on a branch. The repair reached the app's released line when the customer app's integration branch was merged into its
        // `main` (lavkooapp `92ebd6d`, read here from the clone's own ref rather than from a report of it), so the pending state is over
        // and asserting it would now be asserting something false.
        //
        // What is still NOT proved by this, and is why the criteria that cite this class still say so: a released BUILD in the stores is
        // not the same as the app's `main`, and nothing readable from here says which build a device is running. This case proves the
        // source of the released line agrees; the store evidence is a separate row.
        $this->assertSame('toUpperCase', $onTheReleasedLine,
            self::THE_APPS_RELEASED_LINE . ' of the customer app no longer upper-cases the market code. If the repair was reverted there, '
            . 'invert this case back and say so: while the two sides disagree, turning gcc.storefronts.enabled on against a released app '
            . 'build sends every market broadcast to a topic with no subscribers, accepted by the gateway and reported as sent.');

        // 3. And whatever branch sits beside this one uses one of the two rules the app has ever used, not a third nobody has seen.
        $this->assertContains(
            $this->theRuleIn((string) file_get_contents($clone . '/' . self::THE_APPS_TOPIC_BUILDER)),
            self::THE_RULES_THE_APP_HAS_USED,
            'the customer app checked out beside this repository builds its topic suffix by some rule this file does not know. Read it '
            . 'before assuming which spelling it produces: a third rule is a third topic, and a topic nothing publishes to is silent.',
        );

        // 4. The market MAINTENANCE pair: the app half exists, on the branch it was built on, and names this server's own topic.
        $this->assertSame(
            self::THE_PLATFORM_TOPIC_AND_THE_SHARED_SUFFIX,
            $this->theMaintenanceBuilderOn(clone: $clone, ref: self::THE_BRANCH_THE_CUSTOMER_MAINTENANCE_HALF_IS_ON),
            self::THE_BRANCH_THE_CUSTOMER_MAINTENANCE_HALF_IS_ON . ' no longer builds the market maintenance topic from '
            . 'AppConstants.maintenanceModeTopic and the shared suffix. Read it: this server publishes '
            . StorefrontPushTopics::customerMaintenance('KW') . ' from StorefrontLifecycle, and a customer app that builds any other '
            . 'name is subscribed to a topic nothing publishes to -- which is this file\'s whole subject.',
        );

        // 5. And it takes the SAME suffix rule as the marketing family, which is why it is stacked on the repair rather than beside it.
        $this->assertSame('toUpperCase', $onTheMaintenanceBranch,
            'the branch that carries the customer maintenance half must carry the suffix repair too, or the app would publish one family '
            . 'in each case again');

        // 6. And the app's RELEASED line now has BOTH halves of this pair, so a paused market is announced to its customers too.
        //
        // **INVERTED on 2026-12-06, for the same reason as claim 2 and on the same merge**: the customer app's integration branch
        // reached its `main` (lavkooapp `92ebd6d`), and the pending state this used to assert is over. The same caveat applies: this
        // reads the app's SOURCE on a named ref, and a device runs a store BUILD, which nothing here can see.
        $this->assertSame(
            self::THE_PLATFORM_TOPIC_AND_THE_SHARED_SUFFIX,
            $this->theMaintenanceBuilderOn(clone: $clone, ref: self::THE_APPS_RELEASED_LINE),
            self::THE_APPS_RELEASED_LINE . ' of the customer app no longer builds the market maintenance topic. If it was reverted there, '
            . 'invert this case back and say so: while it holds, a released customer build hears only the platform-wide maintenance '
            . 'topic, so a single market paused in maintenance is announced to its sellers and to no customer.',
        );
    }

    /** How one ref of the app clone builds a market's customer maintenance topic. */
    private function theMaintenanceBuilderOn(string $clone, string $ref): string
    {
        $read = new Process(['git', '-C', $clone, 'show', $ref . ':' . self::THE_APPS_TOPIC_BUILDER]);
        $read->run();

        return $this->theMaintenanceBuilderIn($read->isSuccessful() ? $read->getOutput() : '');
    }

    /**
     * Which builder a source carries for a market's customer maintenance topic, read by the member's BODY rather than by one exact
     * spelling of it, so that reformatting the app does not read as a changed rule.
     *
     * A DECLARATION IS WHAT COUNTS, NOT THE WORD. This was first written to treat any occurrence of `maintenanceOf` as a builder, and
     * `origin/gcc/r13-customer-topic-case` answered "a builder this file has not seen" -- because its class docblock NAMES the seller
     * app's `SellerPushTopics.maintenanceOf()` in prose, while declaring no builder of its own. A comment is not code. Only
     * `static String maintenanceOf` counts, which is how Dart writes this member and how `dart format` leaves it; a ref that declared one
     * some other way would answer `NO_MAINTENANCE_BUILDER` and redden claim 4, which is the safe direction -- a missing half reads as
     * missing rather than as agreeing.
     */
    private function theMaintenanceBuilderIn(string $source): string
    {
        if (!str_contains($source, 'static String maintenanceOf')) {
            return self::NO_MAINTENANCE_BUILDER;
        }

        if (preg_match('/static String maintenanceOf\([^)]*\)\s*=>(.*?);/s', $source, $found) !== 1) {
            return self::AN_UNKNOWN_MAINTENANCE_BUILDER;
        }

        return str_contains($found[1], 'AppConstants.maintenanceModeTopic') && str_contains($found[1], '_suffix(')
            ? self::THE_PLATFORM_TOPIC_AND_THE_SHARED_SUFFIX
            : self::AN_UNKNOWN_MAINTENANCE_BUILDER;
    }

    /**
     * Where the customer app's clone is, if it is checked out beside this repository, or null.
     *
     * The parent is SEARCHED rather than counted. This read was written as `dirname(base_path(), 2)`, which is two levels above the Laravel
     * root -- `/home` for a checkout at `/home/user/lavkoo` -- so it resolved to nothing and the case it guards had never once run, in CI
     * or anywhere else. A session that checks the three repositories out side by side is the only place this half CAN be read, so it is
     * worth finding rather than assuming a depth.
     */
    private function theAppsCloneBesideThisRepository(): ?string
    {
        foreach ([dirname(base_path()), dirname(base_path(), 2)] as $parent) {
            if (is_file($parent . self::THE_APPS_CLONE . '/' . self::THE_APPS_TOPIC_BUILDER)) {
                return $parent . self::THE_APPS_CLONE;
            }
        }

        return null;
    }

    /** The rule one ref of the app clone builds its topic suffix by, or null when that ref cannot be read at all. */
    private function theRuleOn(string $clone, string $ref): ?string
    {
        $read = new Process(['git', '-C', $clone, 'show', $ref . ':' . self::THE_APPS_TOPIC_BUILDER]);
        $read->run();

        return $read->isSuccessful() ? $this->theRuleIn($read->getOutput()) : null;
    }

    /** Which of the two known rules this source builds the suffix by, or null for a third nobody has seen. */
    private function theRuleIn(string $source): ?string
    {
        return preg_match('/storefront\.code\.trim\(\)\.(toUpperCase|toLowerCase)\(\)/', $source, $found) === 1
            ? $found[1]
            : null;
    }
}
