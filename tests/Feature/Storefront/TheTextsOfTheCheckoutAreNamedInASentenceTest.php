<?php

declare(strict_types=1);

namespace Tests\Feature\Storefront;

use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Before an order the customer agrees with up to three texts. Their names stood one after the other with nothing between them, and were read as one long name. */
class TheTextsOfTheCheckoutAreNamedInASentenceTest extends TestCase
{
    /** @return array<string, array{string, string, list<string>, string}> the language, its direction, the pages the shop shows, and what is read */
    public static function sentences(): array
    {
        return [
            'three in Arabic' => ['sa', 'rtl', ['privacy-policy', 'refund-policy'], 'أوافق على الشروط والأحكام، سياسة الخصوصية وسياسة استرداد الأموال'],
            'two in Arabic' => ['sa', 'rtl', ['privacy-policy'], 'أوافق على الشروط والأحكام وسياسة الخصوصية'],
            'one in Arabic' => ['sa', 'rtl', [], 'أوافق على الشروط والأحكام'],
            'three in English' => ['en', 'ltr', ['privacy-policy', 'refund-policy'], 'I agree to the Terms and conditions, Privacy policy and Refund policy'],
        ];
    }

    /** @param list<string> $pages */
    #[DataProvider('sentences')]
    public function test_the_texts_are_parted_as_in_a_sentence(string $language, string $direction, array $pages, string $read): void
    {
        session()->put(['local' => $language, 'direction' => $direction]);
        View::addLocation(resource_path('themes/default'));
        $shown = collect([...$pages, 'about-us'])->map(static fn (string $slug): array => ['slug' => $slug, 'default_status' => 1]);

        $sentence = view('web-views.partials._texts-agreed-to', ['web_config' => ['business_pages' => $shown]])->render();

        self::assertSame($read, trim(html_entity_decode(strip_tags($sentence))));
        self::assertSame(1 + count($pages), substr_count($sentence, '<a '));
    }

    /** Every link of the shop is a box, and a line may end before a box: the "and" that Arabic writes onto a word stood alone at the end of its line. */
    public function test_a_named_text_is_a_word_of_its_line(): void
    {
        $sheet = (string) file_get_contents(public_path('assets/lavkoo/css/areas/buying.css'));

        self::assertStringContainsString('.lk-sums__terms a,body.lk .lk-sums .lk-thumb a{display:inline;', $sheet);
        self::assertStringContainsString('body.lk .lk-thumb.lk-thumb .lk-choice a{display:inline;', $sheet);
    }
}
