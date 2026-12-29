<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

/** The app says its language with every question; the two of the taxes answered in the panel's default one whatever it said. */
class TheTaxesAreAnsweredInTheReadersLanguageTest extends TestCase
{
    public function test_a_question_about_taxes_is_read_in_the_language_it_comes_in(): void
    {
        foreach (['en', 'ar'] as $language) {
            $this->getJson('/api/v1/vat-tax/get-taxVat-list?limit=none', ['lang' => $language])->assertForbidden();

            $this->assertSame($language, app()->getLocale());
        }
    }
}
