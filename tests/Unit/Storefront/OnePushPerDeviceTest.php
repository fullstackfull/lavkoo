<?php

namespace Tests\Unit\Storefront;

use App\Services\Notification\OnePushPerDevice;
use PHPUnit\Framework\TestCase;
use Tests\Support\ReadsPushAudiences;

/**
 * One broadcast over several push topics rings a device once, whichever of those topics it is on, and asks the push service nothing it does
 * not answer: at most five topics in one condition, and no `||`.
 */
class OnePushPerDeviceTest extends TestCase
{
    use ReadsPushAudiences;

    /** The platform-wide topic and the own topic of each of the six markets: the most one broadcast is ever sent over. */
    private const TOPICS = ['sixvalley', 'sixvalley_SA', 'sixvalley_AE', 'sixvalley_KW', 'sixvalley_QA', 'sixvalley_BH', 'sixvalley_OM'];

    /** How many topics the push service reads in one condition: its own limit, so it is written here and not read from the class. */
    private const THE_PUSH_SERVICE_READS = 5;

    public function test_up_to_five_topics_ring_every_device_exactly_once_whatever_it_is_on(): void
    {
        foreach (range(1, self::THE_PUSH_SERVICE_READS) as $size) {
            $topics = array_slice(self::TOPICS, 0, $size);

            foreach ($this->everySetOf(topics: $topics) as $onTopics) {
                $told = $this->timesTold(OnePushPerDevice::over(topics: $topics), $onTopics);
                $this->assertSame(1, $told, "of {$size} topics, on " . implode(' and ', $onTopics));
            }
        }
    }

    /** A device that is on more than two markets' topics and not on the first is what the class says it cannot promise; it is never rung twice. */
    public function test_more_than_five_ring_a_device_once_on_any_one_or_two_of_them_and_on_any_of_them_beside_the_first(): void
    {
        foreach ([6, 7] as $size) {
            $topics = array_slice(self::TOPICS, 0, $size);
            $messages = OnePushPerDevice::over(topics: $topics);

            foreach ($this->everySetOf(topics: $topics) as $onTopics) {
                $times = $this->timesTold($messages, $onTopics);
                $promised = count($onTopics) <= 2 || $onTopics[0] === $topics[0];

                $promised
                    ? $this->assertSame(1, $times, "of {$size} topics, on " . implode(' and ', $onTopics))
                    : $this->assertLessThanOrEqual(1, $times, "of {$size} topics, on " . implode(' and ', $onTopics));
            }
        }
    }

    public function test_the_first_topic_is_published_to_as_it_always_was_and_no_condition_reads_more_than_the_push_service_does(): void
    {
        foreach (range(1, count(self::TOPICS)) as $size) {
            $messages = OnePushPerDevice::over(topics: array_slice(self::TOPICS, 0, $size));

            $this->assertCount($size, $messages);
            $this->assertSame(['topic' => 'sixvalley'], $messages[0]);

            foreach (array_slice($messages, 1) as $message) {
                $this->assertSame(['condition'], array_keys($message));
                $this->assertLessThanOrEqual(self::THE_PUSH_SERVICE_READS, substr_count($message['condition'], ' in topics'));
                $this->assertStringNotContainsString('||', $message['condition']);
            }
        }
    }

    public function test_a_broadcast_over_no_topic_is_no_message(): void
    {
        $this->assertSame([], OnePushPerDevice::over(topics: []));
    }
}
