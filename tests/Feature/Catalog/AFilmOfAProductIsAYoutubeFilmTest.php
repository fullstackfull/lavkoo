<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalog\FilmOfAProduct;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The film of a product opens in a frame on its page, so its address is a YouTube film from its first letter to its last. */
final class AFilmOfAProductIsAYoutubeFilmTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function films(): iterable
    {
        yield 'as YouTube gives it' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', 'https://www.youtube.com/embed/dQw4w9WgXcQ'];
        yield 'with where it starts' => [' https://www.youtube.com/embed/dQw4w9WgXcQ?start=30&rel=0 ', 'https://www.youtube.com/embed/dQw4w9WgXcQ?start=30&rel=0'];
        yield 'without the www and over http' => ['http://youtube.com/embed/a_b-c', 'https://www.youtube.com/embed/a_b-c'];
        yield 'without a scheme' => ['www.youtube.com/embed/abc', 'https://www.youtube.com/embed/abc'];
        yield 'the one that keeps no cookies' => ['https://www.youtube-nocookie.com/embed/abc', 'https://www.youtube-nocookie.com/embed/abc'];
    }

    #[DataProvider('films')]
    public function test_a_film_is_opened_over_https(string $given, string $opened): void
    {
        $this->assertSame($opened, FilmOfAProduct::addressOf($given));
    }

    /** @return iterable<string, array{?string}> */
    public static function noFilms(): iterable
    {
        yield 'nothing' => [null];
        yield 'an empty field' => [''];
        yield 'code that mentions YouTube' => ['javascript:alert(1)//https://www.youtube.com/embed/abc'];
        yield 'a line break after the scheme' => ["javascript://www.youtube.com/embed/%0aalert(1)"];
        yield 'another host with YouTube in its path' => ['https://films.example/youtube.com/embed/abc'];
        yield 'another host that begins like it' => ['https://www.youtube.com.films.example/embed/abc'];
        yield 'a way out of the attribute' => ['https://www.youtube.com/embed/abc" onload="alert(1)'];
        yield 'another page of YouTube' => ['https://www.youtube.com/redirect?q=https://films.example'];
    }

    #[DataProvider('noFilms')]
    public function test_anything_else_is_no_film(?string $given): void
    {
        $this->assertNull(FilmOfAProduct::addressOf($given));
    }
}
