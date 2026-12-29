<?php

namespace Tests\Feature\Storefront;

use App\Services\Localization\LanguageOfAFolder;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * An address that is no page reaches none of the middleware that opens the reader's session. The page that said so spoke the first language of the shop: English to
 * whoever read a shop of Syria in Arabic, Arabic to whoever read a shop of Saudi Arabia in English.
 */
final class ThePageOfAnUnknownAddressSpeaksItsReadersLanguageTest extends TestCase
{
    private string $sessions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sessions = storage_path('framework/testing/sessions-' . getmypid());
        File::ensureDirectoryExists($this->sessions);
        config(['session.driver' => 'file', 'session.files' => $this->sessions]);
        session()->forgetDrivers();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sessions);

        parent::tearDown();
    }

    public function test_it_is_in_the_language_the_reader_chose(): void
    {
        foreach ([[LanguageOfAFolder::ofTheShopsArabic(), 'rtl', '/<h1>[^<]*\p{Arabic}/u'], ['en', 'ltr', '/<h1>[A-Z]/']] as [$language, $direction, $words]) {
            $reader = $this->aReaderWhoChose(language: $language, direction: $direction);

            $page = $this->withCookie(config('session.cookie'), $reader)->get('/no-such-page')->assertNotFound()->getContent();

            $this->assertStringContainsString("dir=\"$direction\"", $page);
            $this->assertMatchesRegularExpression($words, $page);
        }
    }

    public function test_a_session_nobody_signed_opens_nothing(): void
    {
        $reader = $this->aReaderWhoChose(language: 'en', direction: 'ltr');

        $this->withUnencryptedCookie(config('session.cookie'), $reader)->get('/no-such-page')->assertNotFound();

        $this->assertNotSame($reader, session()->getId());
        $this->assertFalse(session()->isStarted());
    }

    public function test_what_the_reader_has_in_the_session_is_left_as_it_is(): void
    {
        $reader = $this->aReaderWhoChose(language: 'en', direction: 'ltr');
        $kept = File::get("{$this->sessions}/$reader");

        $this->withCookie(config('session.cookie'), $reader)->get('/no-such-page')->assertNotFound();

        $this->assertStringEqualsFile("{$this->sessions}/$reader", $kept);
    }

    private function aReaderWhoChose(string $language, string $direction): string
    {
        $session = session()->driver();
        $session->setId(null);
        $session->start();
        $session->flush();
        $session->put(['local' => $language, 'direction' => $direction]);
        $session->save();
        session()->forgetDrivers();

        return $session->getId();
    }
}
