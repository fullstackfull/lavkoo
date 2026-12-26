<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\StartSessionThatStaysEnded;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Session\SessionManager;
use Tests\TestCase;

/** Two pages of one browser: one signs out while the other is still loading. */
class ASessionThatEndedStaysEndedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'array']);
    }

    public function test_a_page_that_was_still_loading_does_not_bring_the_session_back(): void
    {
        $id = $this->aSessionOfSomebodySignedIn();
        $handler = $this->sessions()->driver()->getHandler();

        $answer = $this->ask(id: $id, meanwhile: static fn (): bool => $handler->destroy($id));

        $this->assertSame('', (string) $handler->read($id));
        $this->assertSame([], $answer->headers->getCookies(), 'the browser keeps the cookie the sign-out gave it');
    }

    public function test_a_page_loading_beside_no_sign_out_keeps_its_session_as_it_always_did(): void
    {
        $id = $this->aSessionOfSomebodySignedIn();

        $answer = $this->ask(id: $id, meanwhile: static fn () => session()->put('seen', 'yes'));

        $this->assertStringContainsString('seen', (string) $this->sessions()->driver()->getHandler()->read($id));
        $this->assertSame($id, $answer->headers->getCookies()[0]->getValue());
    }

    public function test_a_first_visit_and_a_sign_in_are_kept(): void
    {
        $first = $this->ask(id: null, meanwhile: static fn () => session()->put('seen', 'yes'))->headers->getCookies()[0]->getValue();
        $signedIn = $this->ask(id: $first, meanwhile: static fn (): bool => session()->regenerate(true))->headers->getCookies()[0]->getValue();

        $handler = $this->sessions()->driver()->getHandler();
        $this->assertNotSame($first, $signedIn);
        $this->assertSame('', (string) $handler->read($first));
        $this->assertStringContainsString('seen', (string) $handler->read($signedIn));
    }

    private function aSessionOfSomebodySignedIn(): string
    {
        return $this->ask(id: null, meanwhile: static fn () => session()->put('login_admin', 1))->headers->getCookies()[0]->getValue();
    }

    private function ask(?string $id, callable $meanwhile): Response
    {
        $session = $this->sessions()->driver();
        $session->flush();
        $request = Request::create('/page', cookies: $id === null ? [] : [$session->getName() => $id]);
        app()->instance('request', $request);

        return app(StartSessionThatStaysEnded::class)->handle($request, static function () use ($meanwhile): Response {
            $meanwhile();

            return new Response('page');
        });
    }

    private function sessions(): SessionManager
    {
        return app(SessionManager::class);
    }
}
