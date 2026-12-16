<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The behaviour changes the security release DOES make are listed for the owner, in both places the criterion names (axis-m:405).
 *
 * A release of 24 security fixes is sold on what it closes. What the owner has to decide from is the other half: what will be different for
 * a person using the shop the morning after. Two places carry it -- the guide's `Behaviour changes to know about` line, which is the summary
 * an owner reads first, and each stage's own `What people will notice`, which is what the person applying that stage tells the staff. The
 * existing guards over these documents read the stage ORDER, the smoke tests, the log lines and the rollback; neither reads either of these,
 * and a notice line is exactly the kind of paragraph a rewrite drops, because nothing downstream breaks when it goes.
 *
 * Three properties:
 *
 *   - the guide keeps the line, and the line LISTS -- it names pull requests, so a reader can go to the body of each. A sentence saying
 *     "some behaviour changes" would pass any check for the heading;
 *   - every pull request the guide's line names is one the plan assigns to a stage. A behaviour change advertised for a pull request that
 *     ships in no stage is a change the owner is told about and cannot schedule;
 *   - every stage says what people will notice, including the stage whose answer is "Nothing". An absent heading reads as an omission and a
 *     present one reading "Nothing" is an answer, and only one of those can be acted on.
 *
 * Found by writing it: stage 0 alone said this under a heading of its own -- "What people notice, what employees must be told." -- which
 * answered both questions and matched neither of the plan's two headings elsewhere. The content was right and the wording was the outlier, so
 * the stage now answers each question in the plan's own words, with the same answer, and this reads every stage for the exact heading rather
 * than accepting a second spelling that would let a third appear.
 */
class TheBehaviourChangesAreListedForTheOwnerTest extends TestCase
{
    private const GUIDE = 'docs/gcc/OWNER_PR_GUIDE.md';

    private const RELEASE_PLAN = 'docs/gcc/SECURITY_RELEASE_PLAN.md';

    private const SUMMARY_HEADING = 'Behaviour changes to know about';

    private const NOTICE_HEADING = '**What people will notice';

    /** The stages the plan ships in, stage 0 first. A stage going missing is `SecurityReleaseStagesAreOrderedAndCheckableTest`'s subject. */
    private const STAGES = 6;

    public function test_the_guide_carries_the_behaviour_changes_list_and_names_the_pull_requests(): void
    {
        $line = $this->theGuidesBehaviourChangesLine();

        $this->assertStringContainsString(
            'in the PR body',
            $line,
            'The line has to say where the detail is. A summary with no onward reference is the end of the trail for a reader who wants to '
            . 'know what exactly changes.',
        );

        $this->assertGreaterThanOrEqual(
            3,
            preg_match_all('/#\d+/', $line),
            'The line has to NAME the pull requests whose behaviour changes, not describe that some behaviour changes. It named three on '
            . '2026-12-16 (#52, #51, #46); fewer means a change was dropped from the list or the list became a sentence.',
        );
    }

    public function test_every_pull_request_the_guide_names_is_assigned_to_a_stage_in_the_plan(): void
    {
        preg_match_all('/#(\d+)/', $this->theGuidesBehaviourChangesLine(), $named);
        $stages = $this->stageBySection();

        $this->assertNotEmpty($named[1], 'the guide names no pull request, which the case above is about');

        foreach ($named[1] as $number) {
            $this->assertMatchesRegularExpression(
                '/#' . $number . '\b/',
                $stages,
                'Pull request #' . $number . ' has a behaviour change the guide tells the owner about, and section 3 of ' . self::RELEASE_PLAN
                . ' puts it in no stage. A change the owner is told about and cannot schedule is a change nobody can plan the morning after '
                . 'around.',
            );
        }
    }

    public function test_every_stage_says_what_people_will_notice(): void
    {
        preg_match_all(
            '/^### (Stage \d+)\.[^\n]*\n(.*?)(?=^### Stage|\z)/msu',
            $this->stageBySection(),
            $stages,
            PREG_SET_ORDER,
        );

        $this->assertCount(
            self::STAGES,
            $stages,
            'Section 3 of ' . self::RELEASE_PLAN . ' ships in ' . self::STAGES . ' stages. This case reads each of them, so it has to find '
            . 'them all before it can claim anything about every one.',
        );

        foreach ($stages as $stage) {
            $at = strpos($stage[2], self::NOTICE_HEADING);

            $this->assertNotFalse(
                $at,
                $stage[1] . ' of ' . self::RELEASE_PLAN . ' has to say what people will notice, under that heading, even when the answer is '
                . '"Nothing". A heading that is absent reads as a question nobody asked; one that says Nothing is an answer.',
            );

            $answer = trim(substr($stage[2], $at + strlen(self::NOTICE_HEADING)));
            $answer = trim(ltrim($answer, '.*'), " \t\n");

            $this->assertNotSame(
                '',
                $answer,
                $stage[1] . ' carries the heading and nothing after it.',
            );
        }
    }

    private function theGuidesBehaviourChangesLine(): string
    {
        $guide = $this->read(self::GUIDE);
        $at = strpos($guide, self::SUMMARY_HEADING);

        $this->assertNotFalse(
            $at,
            self::GUIDE . ' has to keep the line "' . self::SUMMARY_HEADING . '". It is the summary an owner reads first, and the criterion '
            . 'cites it by name.',
        );

        $line = strstr(substr($guide, $at), "\n", true);

        return $line === false ? substr($guide, $at) : $line;
    }

    private function stageBySection(): string
    {
        $this->assertSame(
            1,
            preg_match('/^## 3\. Stage by stage\n(.*?)(?=^## 4\.)/msu', $this->read(self::RELEASE_PLAN), $match),
            'section 3 of ' . self::RELEASE_PLAN . ', which is where the stages are',
        );

        return $match[1];
    }

    private function read(string $document): string
    {
        $path = dirname(__DIR__, 3) . '/' . $document;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
