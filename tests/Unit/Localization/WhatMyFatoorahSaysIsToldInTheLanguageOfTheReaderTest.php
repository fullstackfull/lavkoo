<?php

namespace Tests\Unit\Localization;

use App\Services\MyFatoorah\SaidByMyFatoorah;
use Tests\TestCase;

/**
 * The log of MyFatoorah is kept in English. The panel and the customer read it in their own language, except what the provider said itself.
 */
class WhatMyFatoorahSaysIsToldInTheLanguageOfTheReaderTest extends TestCase
{
    /** What the provider's answers are looked up by, and what is sent to a machine: no reader ever sees them. */
    private const READ_BY_NOBODY = [
        'Only a payment verified as paid may be settled.',
        'The payment request this attempt belongs to no longer exists.',
        'Invalid payload',
        'Unauthorized request',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        session()->put('local', 'sa');
    }

    public function test_a_sentence_of_this_shop_is_arabic_for_an_arabic_reader(): void
    {
        $sentences = $this->sentencesTheServicesStore();
        $this->assertGreaterThan(35, count($sentences));

        $this->assertSame([], array_values(array_filter($sentences, static fn (string $sentence): bool => preg_match('/\p{Arabic}/u', SaidByMyFatoorah::of($sentence)) !== 1)));
    }

    public function test_a_sentence_with_a_figure_keeps_its_figure(): void
    {
        $this->assertStringContainsString('7', SaidByMyFatoorah::of('Connected. 7 payment method(s) are enabled on this MyFatoorah account.'));
        $this->assertStringContainsString('KWD', SaidByMyFatoorah::of('Connected, but this account reports no KWD payment methods. Ask MyFatoorah to enable KWD.'));
        $this->assertMatchesRegularExpression('/KWD.2\.500|2\.500.KWD/u', SaidByMyFatoorah::of('Only 2.500 KWD is left to refund on this payment.'));
        $this->assertMatchesRegularExpression('/^[^A-Za-z]+$/u', SaidByMyFatoorah::of('Paid 99.00 but the order total is 100.00.'));
    }

    public function test_only_what_is_asked_again_by_itself_says_so(): void
    {
        $byItself = translate('the_provider_did_not_answer_we_ask_again_by_ourselves');

        $this->assertSame($byItself, SaidByMyFatoorah::of('Could not confirm with MyFatoorah yet; left for reconciliation.'));
        $this->assertNotSame($byItself, SaidByMyFatoorah::of('MyFatoorah could not be reached.'));
        $this->assertNotSame($byItself, SaidByMyFatoorah::of('No response from MyFatoorah.'));
    }

    public function test_what_the_provider_said_itself_stays_as_it_came(): void
    {
        $this->assertSame('Card declined by issuer (05)', SaidByMyFatoorah::of('Card declined by issuer (05)'));
        $this->assertSame('', SaidByMyFatoorah::of(null));
    }

    /** @return list<string> every whole sentence the services write themselves */
    private function sentencesTheServicesStore(): array
    {
        $found = [];
        foreach ([...glob(base_path('app/Services/MyFatoorah/*.php')), base_path('app/Http/Controllers/Admin/MyFatoorah/SettingsController.php')] as $file) {
            if (basename($file) === 'SaidByMyFatoorah.php') {
                continue;
            }
            foreach (token_get_all(file_get_contents($file)) as $token) {
                if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING && preg_match("/^'[A-Z][A-Za-z]+ [^']* [^']*\.'$/", $token[1])) {
                    $found[] = trim($token[1], "'");
                }
            }
        }

        return array_values(array_diff(array_unique($found), self::READ_BY_NOBODY));
    }
}
