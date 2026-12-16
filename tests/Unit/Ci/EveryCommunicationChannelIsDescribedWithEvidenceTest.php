<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * E06's inventory of the communication channels still describes every channel, with a mechanism for each thing it claims to describe
 * (axis-i:432).
 *
 * The criterion is a claim about a DOCUMENT: that every channel -- e-mail, SMS, OTP, WhatsApp, push, in-app -- has its account, its
 * templates, its languages, its triggers, its queue and its audience written down with file and line evidence, in sections 2.1 to 2.5 of
 * `E06-communications-compliance-activation.md` and in findings E06-F01 to F23. Nothing read it. A report of this kind does not go wrong
 * by being contradicted; it goes wrong by a channel quietly dropping out of the table, or by a paragraph that once named
 * `MailConfigServiceProvider` being rewritten into a sentence about e-mail in general.
 *
 * So three properties, each one a reader cannot check for themselves:
 *
 *   - the five sections and the twenty-three findings the criterion cites are all still there, numbered as it cites them;
 *   - every channel has a row in the inventory, every row answers all six of the table's questions, and the channel has a section of its
 *     own below it that names a MECHANISM -- a class, a trait, a settings key, a table, a topic -- for each thing the criterion lists;
 *   - every mechanism named is still in the tree, and the sections carry file-and-line citations in quantity.
 *
 * What this does NOT check: whether a sentence is TRUE. `AuditCitationsResolveTest` follows every citation under `docs/gcc` to the line, at
 * the SHA the reports were read at, which is the right check for a line number and the wrong one for "does this file still exist", because
 * a file deleted since would resolve at the old SHA and be gone today. That is the gap this file's last case fills, and the two readings
 * are deliberately different.
 *
 * The assertions are ASCII throughout although the report is in Arabic: the channel names, the settings keys, the class names, the topic
 * names and the paths are the parts of it a guard can pin without putting Arabic prose into a test file, and they are also the parts a
 * reader would check. The one exception is the Zender row, whose label carries Arabic inside its brackets, so it is matched by its prefix.
 */
class EveryCommunicationChannelIsDescribedWithEvidenceTest extends TestCase
{
    private const REPORT = 'docs/gcc/audits/2026-11-12-0115-discovery-01/evidence/E06-communications-compliance-activation.md';

    /** The sections the criterion cites, which are also the order a reader meets them in. */
    private const SECTIONS = ['2.1', '2.2', '2.3', '2.4', '2.5'];

    /** The findings the criterion cites, as a closed range: F01 to F23. */
    private const FIRST_FINDING = 1;

    private const LAST_FINDING = 23;

    /**
     * The inventory's rows, by the ASCII prefix each begins with. Every channel the criterion names is here; `Web Push`, `Zender` and the
     * support chat are here too, because a row that left the table would be a channel that stopped being described.
     */
    private const INVENTORY_ROWS = [
        'push' => '| Push (FCM HTTP v1) |',
        'web push' => '| Web Push |',
        'e-mail' => '| E-mail |',
        'SMS OTP' => '| SMS OTP |',
        'Zender, which is SMS or WhatsApp' => '| Zender (',
        'WhatsApp through Chatwoot' => '| WhatsApp (Chatwoot) |',
        'in-app' => '| In-app |',
    ];

    /**
     * What each section has to name, by the mechanism rather than by the word. A paragraph can be rewritten around a subject and keep its
     * length; it cannot keep naming `QueuedMailDelivery` while saying nothing about the queue.
     *
     * Read as (section => dimension => the tokens that stand for it):
     *
     *   - 2.1 is the inventory, so the tables and the row labels are there;
     *   - 2.2 is push: the sender, the template table, the recipient's language, the trigger, the queue and the topics an app subscribes to;
     *   - 2.3 is e-mail: the one sender identity, the templates, the language the queue worker has, the key list and the queued delivery;
     *   - 2.4 is SMS, OTP and WhatsApp: the provider order, where each account is stored, the template mapping, and the automation that is
     *     declared and called by nothing;
     *   - 2.5 is the audience: the mailing list, the segments, the campaigns and the consent gate.
     */
    private const MECHANISMS = [
        '2.1' => [
            'the push template table' => ['notification_messages'],
            'the e-mail template table' => ['email_templates'],
            'the in-app tables' => ['notification_seens', 'seller_notification_deliveries'],
            'the OTP provider row' => ['zender_settings'],
        ],
        '2.2' => [
            'the sender' => ['PushNotificationTrait', 'push_notification_key'],
            'the templates' => ['NotificationMessage'],
            'the language' => ['app_language'],
            'the trigger' => ['OrderStatusEvent'],
            'the queue' => ['OrderStatusListener', 'ShouldQueue'],
            'the audience' => ['sixvalley', 'theme_updates_user_app'],
            'the in-app store' => ['notifications', 'SellerNotifier'],
        ],
        '2.3' => [
            'the one sender identity' => ['MailConfigServiceProvider'],
            'the templates' => ['EmailTemplateTrait', 'EmailTemplate'],
            'the language' => ['getDefaultLanguage'],
            'the trigger list' => ['EmailTemplateKey'],
            'the queue' => ['QueuedMailDelivery'],
        ],
        '2.4' => [
            'the provider order' => ['SMSModule'],
            'where the SMS account is stored' => ['addon_settings'],
            'the OTP sender' => ['ZenderOtpService', 'ZenderSetting'],
            'the WhatsApp account' => ['ChatwootService', 'integration_settings'],
            'the WhatsApp templates' => ['NotificationTemplateMapping'],
            'the automation nothing calls' => ['NotificationAutomationService'],
            'the one marketing send' => ['CartMarketingController'],
        ],
        '2.5' => [
            'the mailing list' => ['subscriptions'],
            'the segments' => ['customer_segments'],
            'the campaigns' => ['ExperienceCampaign', 'CampaignResolver'],
            'the consent gate' => ['PrivacyGate'],
        ],
    ];

    /** The trees a mechanism has to be found in: a name only the report holds is a name, not a mechanism. */
    private const APPLICATION = ['app', 'config', 'database', 'routes', 'Modules', 'resources/views'];

    /** Citations counted in the five sections on 2026-12-16. A floor: a section rewritten into prose would lose them by the dozen. */
    private const CITATIONS_SEEN = 85;

    public function test_the_report_carries_the_five_sections_the_criterion_cites(): void
    {
        $report = $this->report();
        $previous = -1;

        foreach (self::SECTIONS as $number) {
            $at = strpos($report, '### ' . $number . ' ');

            $this->assertNotFalse($at, 'Section ' . $number . ' of ' . self::REPORT . ' is cited by axis-i:432 by its number, so its '
                . 'heading has to be there and has to be numbered that way.');
            $this->assertGreaterThan($previous, $at, 'Section ' . $number . ' comes after the one before it. A reader following the '
                . 'criterion reads them in the order it cites them.');

            $previous = $at;
        }

        $this->assertNotFalse(strpos($report, '### 2.6 '), 'Section 2.6 has to follow 2.5, or the five sections are the whole of chapter '
            . '2 and the bound this guard reads them between is not the bound the criterion means.');
    }

    public function test_every_finding_number_the_criterion_names_is_in_the_report(): void
    {
        $report = $this->report();

        for ($number = self::FIRST_FINDING; $number <= self::LAST_FINDING; $number++) {
            $finding = sprintf('E06-F%02d', $number);

            $this->assertStringContainsString($finding, $report, $finding . ' is inside the range axis-i:432 cites (E06-F01 to F23), so '
                . 'the report has to hold it. A gap in the range is a finding that was dropped, and the criterion still claims it.');
        }

        preg_match_all('/E06-F(\d+)/', $report, $found);
        $highest = max(array_map('intval', $found[1]));

        $this->assertSame(
            self::LAST_FINDING,
            $highest,
            'The criterion cites the range as closed at F' . self::LAST_FINDING . '. A finding past it is one the criterion does not '
            . 'claim, so either the report or the criterion is wrong and a reader cannot tell which.',
        );
    }

    public function test_the_inventory_names_every_channel_and_each_row_answers_all_six_questions(): void
    {
        $inventory = $this->sectionNamed('2.1');

        foreach (self::INVENTORY_ROWS as $channel => $prefix) {
            $this->assertStringContainsString($prefix, $inventory, 'The inventory in section 2.1 has to keep a row for ' . $channel
                . '. The criterion claims every channel is described; a channel with no row is described nowhere.');
        }

        preg_match_all('/^\|(.+)\|\s*$/mu', $inventory, $rows);

        $this->assertGreaterThanOrEqual(
            count(self::INVENTORY_ROWS) + 2,
            count($rows[1]),
            'The table needs a header, a separator and a row per channel.',
        );

        foreach ($rows[1] as $index => $row) {
            $this->assertCount(
                6,
                explode('|', $row),
                'Row ' . $index . ' of the inventory has to answer all six of the table\'s questions -- the channel, its account, where '
                . 'its configuration is stored, its templates and languages, its triggers and its queue. A row short of a cell is a '
                . 'channel one of those questions was never asked of.',
            );
        }
    }

    public function test_each_dimension_names_a_mechanism_and_the_tree_still_holds_it(): void
    {
        foreach (self::MECHANISMS as $number => $dimensions) {
            $section = $this->sectionNamed($number);

            foreach ($dimensions as $dimension => $tokens) {
                foreach ($tokens as $token) {
                    $this->assertStringContainsString(
                        $token,
                        $section,
                        'Section ' . $number . ' has to name `' . $token . '` for ' . $dimension . '. A paragraph can be rewritten around '
                        . 'its subject and keep its length; what it cannot do is keep naming the thing that does the work.',
                    );

                    $this->assertTrue(
                        $this->isInTheTree($token),
                        '`' . $token . '`, which section ' . $number . ' names for ' . $dimension . ', is in none of '
                        . implode(', ', self::APPLICATION) . '. A mechanism the tree does not hold is a name, and the criterion claims '
                        . 'file and line evidence.',
                    );
                }
            }
        }
    }

    public function test_the_five_sections_carry_file_and_line_evidence_and_every_file_is_still_there(): void
    {
        $citations = [];

        foreach (self::SECTIONS as $number) {
            preg_match_all('/`lavkoo:([A-Za-z0-9_\/.\-]+):(\d+)(?:-\d+)?`/', $this->sectionNamed($number), $found, PREG_SET_ORDER);
            $citations = array_merge($citations, $found);
        }

        $this->assertGreaterThanOrEqual(
            (int) (self::CITATIONS_SEEN * 0.8),
            count($citations),
            'Far fewer file-and-line citations were found in sections ' . self::SECTIONS[0] . ' to '
            . self::SECTIONS[count(self::SECTIONS) - 1] . ' than the ' . self::CITATIONS_SEEN . ' of 2026-12-16. The criterion\'s own words are "with file and line evidence", and '
            . 'prose that lost its citations still reads as a description.',
        );

        $gone = [];

        foreach ($citations as $citation) {
            if (!is_file(dirname(__DIR__, 3) . '/' . $citation[1])) {
                $gone[] = $citation[1] . ':' . $citation[2];
            }
        }

        $this->assertSame(
            [],
            array_unique($gone),
            "These files are cited by E06 sections 2.1 to 2.5 and are not in the tree today:\n  " . implode("\n  ", array_unique($gone))
            . "\nThe line numbers are pinned at the report's own SHA by AuditCitationsResolveTest, which is the right check for a line "
            . 'and the wrong one for a file: a file deleted since resolves there and is gone here.',
        );
    }

    private function isInTheTree(string $token): bool
    {
        foreach (self::APPLICATION as $tree) {
            $directory = dirname(__DIR__, 3) . '/' . $tree;

            if (!is_dir($directory)) {
                continue;
            }

            exec('grep -rlF ' . escapeshellarg($token) . ' ' . escapeshellarg($directory) . ' 2>/dev/null | head -1', $found);

            if ($found !== []) {
                return true;
            }
        }

        return false;
    }

    private function sectionNamed(string $number): string
    {
        $pattern = '/^### ' . preg_quote($number, '/') . ' [^\n]*\n(.*?)(?=^### |\z)/msu';

        $this->assertSame(1, preg_match($pattern, $this->report(), $match), 'section ' . $number . ' of ' . self::REPORT);

        return $match[1];
    }

    private function report(): string
    {
        $path = dirname(__DIR__, 3) . '/' . self::REPORT;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
