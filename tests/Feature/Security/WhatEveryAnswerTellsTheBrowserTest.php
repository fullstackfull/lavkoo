<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\SayHowAPageMayBeUsed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The protective headers of an answer, and the limit an account has of its own on the sign-in doors. */
class WhatEveryAnswerTellsTheBrowserTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function addresses(): iterable
    {
        yield 'a page of the administration' => ['/admin/dashboard', 'SAMEORIGIN'];
        yield 'a page of a shop' => ['/vendor/dashboard', 'SAMEORIGIN'];
        yield 'the sign-in of the administration' => ['/login/admin', 'SAMEORIGIN'];
        yield 'the shop, which the theme editor frames' => ['/products', null];
        yield 'an answer of the API' => ['/api/v1/products/latest', null];
    }

    #[DataProvider('addresses')]
    public function test_an_answer_is_what_it_says_and_only_a_panel_frames_a_panel(string $address, ?string $framedBy): void
    {
        $request = Request::create($address);
        app()->instance('request', $request);

        $headers = app(SayHowAPageMayBeUsed::class)->handle($request, static fn (): Response => new Response('page'))->headers;

        $this->assertSame(
            ['nosniff', 'strict-origin-when-cross-origin', $framedBy],
            [$headers->get('X-Content-Type-Options'), $headers->get('Referrer-Policy'), $headers->get('X-Frame-Options')],
        );
    }

    public function test_guesses_at_one_account_are_counted_together_whatever_address_they_come_from(): void
    {
        $ofAnAccount = fn (string $email, string $ip): string => $this->limitsOf(['email' => $email], $ip)[1]->key;

        $this->assertSame($ofAnAccount('Shop@example.test', '10.0.0.1'), $ofAnAccount('shop@example.test ', '10.9.9.9'));
        $this->assertNotSame($ofAnAccount('shop@example.test', '10.0.0.1'), $ofAnAccount('other@example.test', '10.0.0.1'));
        $this->assertSame([30, 600], [$this->limitsOf(['phone' => '500'], '10.0.0.1')[1]->maxAttempts, $this->limitsOf(['phone' => '500'], '10.0.0.1')[1]->decaySeconds]);
        $this->assertCount(1, $this->limitsOf([], '10.0.0.1'), 'a request that names no account is counted by its address alone');
    }

    /** @return list<Limit> */
    private function limitsOf(array $sent, string $ip): array
    {
        $limits = RateLimiter::limiter('auth')(Request::create('/api/v3/seller/auth/login', 'POST', $sent, server: ['REMOTE_ADDR' => $ip]));

        return is_array($limits) ? $limits : [$limits];
    }
}
