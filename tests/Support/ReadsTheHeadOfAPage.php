<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;

/** What the head of an opened page tells a search engine and a shared link, each value as often as it is said. */
trait ReadsTheHeadOfAPage
{
    /** @return list<string> */
    protected function canonicalsOf(TestResponse $page): array
    {
        preg_match_all('/<link\s+rel="canonical"\s+href="([^"]*)"/', $page->getContent(), $found);

        return array_map(html_entity_decode(...), $found[1]);
    }

    /** @return array<string, string> language tag => address, in the order the page gives them */
    protected function alternatesOf(TestResponse $page): array
    {
        preg_match_all('/<link\s+rel="alternate"(?:\s+type="text\/html")?\s+hreflang="([^"]*)"\s+href="([^"]*)"/', $page->getContent(), $found);

        return array_combine($found[1], array_map(html_entity_decode(...), $found[2]));
    }

    /** @return list<string> every value the head gives this word, however many times it is said */
    protected function saidInTheHead(TestResponse $page, string $word): array
    {
        preg_match_all('/<meta\s+(?:name|property)="' . preg_quote($word, '/') . '"\s+content="([^"]*)"/', $page->getContent(), $found);

        return array_map(html_entity_decode(...), $found[1]);
    }

    /** @return list<array<string, mixed>> what the page tells a machine, each block read */
    protected function structuredDataOf(TestResponse $page): array
    {
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $page->getContent(), $found);

        return array_map(static fn (string $json): array => json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR), $found[1]);
    }
}
