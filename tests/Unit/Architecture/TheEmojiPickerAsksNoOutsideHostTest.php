<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/** The emojis of a conversation came from a public CDN, so the picker was empty wherever that host did not answer. They are served with the panel. */
final class TheEmojiPickerAsksNoOutsideHostTest extends TestCase
{
    public function test_the_list_of_emojis_is_served_with_the_picker(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['public/assets/back-end/js', 'public/assets/front-end/js', 'resources/assets/back-end/js', 'resources/assets/front-end/js'] as $folder) {
            $script = file_get_contents("$root/$folder/picmo-emoji.js");
            preg_match_all('~https?://([^/"\'`\s]+)~', $script, $hosts);

            $this->assertSame([], array_values(array_diff(array_unique($hosts[1]), ['www.w3.org', 'fontawesome.com'])), $folder);
            $this->assertStringContainsString('"../../lavkoo/emojibase"', $script);
        }

        $emojis = json_decode(file_get_contents("$root/public/assets/lavkoo/emojibase/en/data.json"), associative: true);
        $this->assertGreaterThan(1500, count($emojis));
        $this->assertNotEmpty(json_decode(file_get_contents("$root/public/assets/lavkoo/emojibase/en/messages.json"), associative: true)['groups']);
    }
}
