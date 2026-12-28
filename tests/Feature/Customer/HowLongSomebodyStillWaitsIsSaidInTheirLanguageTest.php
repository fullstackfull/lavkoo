<?php

namespace Tests\Feature\Customer;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A customer who asked for too many codes is told how long to wait. The sentence is joined from two parts in code, so the first part carries the space between them,
 * and the time is written in the language of the reader.
 */
class HowLongSomebodyStillWaitsIsSaidInTheirLanguageTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: string}> */
    public static function readers(): iterable
    {
        yield 'Saudi Arabia' => ['sa', 'حاول من جديد بعد دقيقتين 5 ثواني'];
        yield 'the Emirates' => ['ae', 'حاول من جديد بعد دقيقتين 5 ثواني'];
        yield 'Kuwait' => ['ks', 'حاول من جديد بعد دقيقتين 5 ثواني'];
        yield 'Spanish' => ['es', 'Vuelve a probar en 2 minutos 5 segundos'];
    }

    #[DataProvider('readers')]
    public function test_the_time_stands_apart_from_the_words_and_in_the_same_language(string $language, string $said): void
    {
        app()->setLocale($language);
        session()->put('local', $language);

        $this->assertSame($said, translate('please_try_again_after_') . waitingTime(seconds: 125));
    }

    public function test_the_kinds_of_file_stand_apart_from_the_words_before_them(): void
    {
        foreach (['sa', 'ae', 'ks', 'bd', 'es', 'in', 'en'] as $language) {
            $words = include base_path("resources/lang/{$language}/new-messages.php");
            foreach (['The_image_type_must_be_', 'The_logo_type_must_be_', 'The_banner_type_must_be_', 'The_bottom_banner_type_must_be_', 'please_try_again_after_'] as $key) {
                if (isset($words[$key])) {
                    $this->assertStringEndsWith(' ', $words[$key], "{$language}: {$key} is joined in code with what follows it");
                }
            }
        }
    }
}
