<?php

namespace Tests\Feature\Localization;

use App\Services\Storefront\LonePage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\TestCase;

/**
 * The link of a letter, an abandoned cart or a bought file is signed, and a cut or old one is refused. The page said why in the framework's own English, "Invalid signature.",
 * to a reader of the Arabic shop too.
 */
class ARefusedLinkIsExplainedInTheLanguageOfThePageTest extends TestCase
{
    public function test_a_cut_or_old_link_is_explained_in_the_language_of_the_page(): void
    {
        session()->put('local', 'sa');
        $this->assertSame('هذا الرابط غير مكتمل أو لم يعد صالحًا.', LonePage::whyItIsRefused(new InvalidSignatureException()));

        session()->put('local', 'en');
        $this->assertSame('This link is incomplete or no longer works.', LonePage::whyItIsRefused(new InvalidSignatureException()));
    }

    public function test_a_refusal_without_words_of_its_own_is_explained_too(): void
    {
        session()->put('local', 'sa');
        $sentence = translate('it_belongs_to_somebody_else_or_asks_for_a_right_you_do_not_have');

        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $sentence);
        $this->assertSame($sentence, LonePage::whyItIsRefused(new AccessDeniedHttpException()));
        $this->assertSame($sentence, LonePage::whyItIsRefused(new AuthorizationException()), 'the framework says "This action is unauthorized."');
    }

    public function test_whoever_refused_with_words_is_quoted(): void
    {
        $this->assertSame('هذا الطلب لمتجر آخر', LonePage::whyItIsRefused(new AccessDeniedHttpException('هذا الطلب لمتجر آخر')));
    }

    public function test_the_page_of_a_refusal_asks_for_that_sentence(): void
    {
        $this->assertStringContainsString('LonePage::whyItIsRefused($exception)', file_get_contents(resource_path('views/errors/403.blade.php')));
    }
}
