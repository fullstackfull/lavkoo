<?php

namespace App\Listeners\Security;

use App\Services\Identity\PasswordBehindASession;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Auth\Events\Login;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Auth;

/**
 * A session of the website or of the seller panel lasts as long as the password it was opened under: the first request it makes after another one was
 * chosen finds nobody signed in. It is asked where the guard reads the person, so every page is covered and none reads anything more.
 */
final readonly class EndTheSessionsOfAnOldPassword
{
    public function __construct(private PasswordBehindASession $passwords)
    {
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [Login::class => 'onLogin', Authenticated::class => 'onAuthenticated'];
    }

    public function onLogin(Login $event): void
    {
        $this->passwords->keep(guard: $event->guard, person: $event->user);
        $this->passwords->noteTheSignIn(guard: $event->guard);
    }

    public function onAuthenticated(Authenticated $event): void
    {
        if (!$this->passwords->isStillGood(guard: $event->guard, person: $event->user)) {
            Auth::guard($event->guard)->logoutCurrentDevice();
        }
    }
}
