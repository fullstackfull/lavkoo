<?php

namespace Tests\Unit\Theme;

use PHPUnit\Framework\TestCase;

/** An address the page gives a script may carry the market already: written behind a second question mark, what is asked for is never read and every list comes back empty. */
class TheEditorAddsToTheAddressesItIsGivenTest extends TestCase
{
    public function test_no_script_writes_its_own_question_mark_behind_an_address_of_the_page(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../../resources/assets/lavkoo/builder.js');

        $this->assertStringContainsString('withQuery(root.dataset.urlResources, {', $script);
        $this->assertDoesNotMatchRegularExpression('/dataset\.url\w+\s*\+\s*[\'"]\?/', $script);
    }
}
