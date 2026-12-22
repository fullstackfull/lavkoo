<?php

namespace Tests\Support;

/**
 * Reads whom a push message is addressed to the way the push service does: a device hears a topic it is on, and a condition over several
 * that is true of the topics it is on. Only the conditions this platform writes are read, topics joined by `&&` and taken out by `!`, so any
 * other shape fails the test that meets it.
 */
trait ReadsPushAudiences
{
    /**
     * @param list<array<string, mixed>> $messages each with a `topic` or a `condition`
     * @param list<string> $onTopics the topics one device is on
     * @return int how many of the messages ring that device
     */
    private function timesTold(array $messages, array $onTopics): int
    {
        return count(array_filter($messages, fn (array $message): bool => isset($message['condition'])
            ? $this->isTrueOf(condition: $message['condition'], onTopics: $onTopics)
            : in_array($message['topic'] ?? null, $onTopics, true)));
    }

    /** @param list<string> $onTopics */
    private function isTrueOf(string $condition, array $onTopics): bool
    {
        foreach (explode(' && ', $condition) as $term) {
            $isATerm = preg_match('/^(?<not>!\()?\'(?<topic>[\w.~%-]+)\' in topics(?(not)\))$/', $term, $read);
            $this->assertSame(1, $isATerm, "the push service is asked something else: {$condition}");

            if (in_array($read['topic'], $onTopics, true) === ($read['not'] !== '')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $topics
     * @return list<list<string>> every set of these topics one device can be on, the empty one aside
     */
    private function everySetOf(array $topics): array
    {
        $sets = [[]];

        foreach ($topics as $topic) {
            $sets = [...$sets, ...array_map(static fn (array $set): array => [...$set, $topic], $sets)];
        }

        return array_slice($sets, 1);
    }
}
