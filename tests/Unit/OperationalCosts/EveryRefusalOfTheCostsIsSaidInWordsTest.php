<?php

namespace Tests\Unit\OperationalCosts;

use App\Http\Controllers\Admin\OperationalCosts\RefusalInWords;
use ReflectionClassConstant;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * The services refuse a contract or an invoice with an English sentence. A person who works in Arabic has to read why in Arabic: every sentence a form can bring about is in the
 * list of RefusalInWords, and every key of that list has its words.
 */
class EveryRefusalOfTheCostsIsSaidInWordsTest extends TestCase
{
    /** What only a request nobody can make with the forms brings about: a value that is not among the choices of a select. */
    private const NO_FORM_SENDS_IT = ['~^Unknown ~', '~is not a service a contract can price~', '~^A daily charge is multiplied by~', '~^A quantity tier is~', '~unknown kind of cost~', '~settings are malformed~', '~^The invoice needs its~'];

    public function test_every_sentence_of_the_services_is_in_the_list(): void
    {
        $sentences = $this->sentencesOfTheServices();
        $this->assertGreaterThan(40, count($sentences));

        $unsaid = array_filter($sentences, fn (string $sentence): bool => !$this->saysOneOf($sentence, array_keys($this->list())) && !$this->saysOneOf($sentence, self::NO_FORM_SENDS_IT));

        $this->assertSame([], array_values($unsaid));
    }

    public function test_every_key_of_the_list_has_its_words(): void
    {
        foreach (['sa', 'en'] as $language) {
            $words = require base_path("resources/lang/{$language}/new-messages.php");
            $this->assertSame([], array_values(array_diff($this->list(), array_keys($words))), $language);
        }
    }

    /** @return array<string, string> */
    private function list(): array
    {
        return (new ReflectionClassConstant(RefusalInWords::class, 'SENTENCES'))->getValue();
    }

    /** @param list<string> $patterns */
    private function saysOneOf(string $sentence, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $sentence) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the sentences as they are written, a value in them stands as a 1 */
    private function sentencesOfTheServices(): array
    {
        $sentences = [];
        foreach (Finder::create()->files()->in(app_path('Services/OperationalCosts'))->name('*.php') as $file) {
            preg_match_all('/new InvalidContractChange\((?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")\)/', $file->getContents(), $found, PREG_SET_ORDER);
            foreach ($found as $one) {
                $sentences[] = preg_replace('/\{\$[^}]*\}/', '1', ($one[2] ?? '') !== '' ? $one[2] : $one[1]);
            }
        }

        return $sentences;
    }
}
