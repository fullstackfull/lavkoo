<?php

namespace Tests\Unit\Localization;

use App\Services\Localization\ScriptWords;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The sentences nobody wrote a call for, the framework's own refusal of a field and what a script says by itself, are in the language of the page. */
class ARefusedFieldIsExplainedInTheReadersLanguageTest extends TestCase
{
    /** @return array<string, array{string, string|null, string}> the locale of the page, the language the reader chose, the letters it is written in */
    public static function readers(): array
    {
        return [
            'a Saudi who chose Arabic' => ['ar', 'sa', '/\p{Arabic}/u'],
            'an Arab who chose nothing' => ['ar', null, '/\p{Arabic}/u'],
            'a Kuwaiti' => ['ar', 'ks', '/\p{Arabic}/u'],
            'an Emirati' => ['ar', 'ae', '/\p{Arabic}/u'],
            'a reader of English' => ['en', 'en', '/^[\x20-\x7E]+$/'],
        ];
    }

    #[DataProvider('readers')]
    public function test_the_refusal_of_a_field_is_in_the_letters_of_the_reader(string $locale, ?string $chosen, string $letters): void
    {
        session()->start();
        session(['local' => $chosen]);
        app()->setLocale($locale);

        $said = Validator::make(['email' => 'nobody'], ['email' => 'email'])->errors()->first('email');

        $this->assertMatchesRegularExpression($letters, $said);
        $this->assertStringNotContainsString('validation.', $said);
    }

    public function test_a_script_is_given_its_sentences_in_the_language_of_the_page(): void
    {
        $english = $this->whatThePageGives(language: 'en');
        $arabic = $this->whatThePageGives(language: 'sa');

        $this->assertSame(array_keys(ScriptWords::all()), array_keys($arabic));
        $this->assertSame('The date range is not valid', trim($english['Invalid date range!'], '. '));
        foreach ($arabic as $sentence => $said) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $said, $sentence);
        }
    }

    /** @return array<string, string> */
    private function whatThePageGives(string $language): array
    {
        session(['local' => $language]);
        app()->setLocale(getLanguageCode(country_code: $language));
        preg_match('/window\.scriptWords = (\{.*\});/', view('layouts.partials._script-words')->render(), $found);

        return json_decode($found[1], true);
    }
}
