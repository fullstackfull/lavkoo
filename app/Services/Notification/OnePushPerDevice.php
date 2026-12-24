<?php

namespace App\Services\Notification;

/**
 * One broadcast over several push topics, as the messages that tell a device ONCE whichever of those topics it holds.
 *
 * Published topic by topic, a phone that holds two of them is told twice, and a phone does hold two while its market moves from the
 * platform's old topic to one of its own. So the first topic is published to as it always was, and each further one is published to a
 * CONDITION: the devices that hold this topic and none of the topics another message already answers for.
 *
 * What the push service reads decides the shape of a condition:
 *
 *   - at most FIVE topics, so a broadcast over more of them is always several messages;
 *   - `&&` and `!`. It accepts `||` as well, which would say the same in fewer messages, and messages addressed that way have been
 *     reported as accepted and never delivered, so none is sent.
 *
 * **UP TO FIVE TOPICS EVERY DEVICE IS TOLD EXACTLY ONCE.** Over more than five no set of conditions can promise that for every combination,
 * because none of them sees all the topics. What is promised then is what a device can really hold: any one of the topics, any two of
 * them, and any number of them beside the first. A device that holds three or more markets' topics and not the first is outside it: the
 * app and the browser keep one market at a time.
 */
final class OnePushPerDevice
{
    /** How many topics the push service reads in one condition. */
    public const TOPICS_PER_CONDITION = 5;

    /**
     * @param list<string> $topics the first one is what a device that holds several of them is told through
     * @return list<array{topic: string}|array{condition: string}>
     */
    public static function over(array $topics): array
    {
        $messages = [];

        foreach ($topics as $position => $topic) {
            $answeredByAnother = self::answeredByAnotherMessage(topics: $topics, position: $position);
            $messages[] = $answeredByAnother === [] ? ['topic' => $topic] : ['condition' => self::holdersOf(topic: $topic, butNotOf: $answeredByAnother)];
        }

        return $messages;
    }

    /**
     * The topics this message leaves to another one.
     *
     * While they all fit in one condition, that is every topic before this one. Past that, every topic still leaves the first one to its own
     * message, and the rest stand in a circle in which each leaves the nearer half ahead of it: of any two, exactly one gives way.
     *
     * @param list<string> $topics
     * @return list<string>
     */
    private static function answeredByAnotherMessage(array $topics, int $position): array
    {
        if ($position === 0 || count($topics) <= self::TOPICS_PER_CONDITION) {
            return array_slice($topics, 0, $position);
        }

        $first = array_shift($topics);
        $size = count($topics);
        $answeredByAnother = [$first];

        for ($step = 1; $step <= intdiv($size, 2); $step++) {
            $ahead = $position - 1 + $step;

            // In a circle of an even number the two opposite ones are equally far apart, and the earlier of them gives way.
            if ($step * 2 !== $size || $ahead < $size) {
                $answeredByAnother[] = $topics[$ahead % $size];
            }
        }

        return array_slice($answeredByAnother, 0, self::TOPICS_PER_CONDITION - 1);
    }

    /** @param list<string> $butNotOf */
    private static function holdersOf(string $topic, array $butNotOf): string
    {
        return implode(' && ', [
            "'{$topic}' in topics",
            ...array_map(static fn (string $other): string => "!('{$other}' in topics)", $butNotOf),
        ]);
    }
}
