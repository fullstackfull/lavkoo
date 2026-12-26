<?php

namespace App\Http\Middleware;

use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Symfony\Component\HttpFoundation\Response;

/** A request that was still running while its session was ended elsewhere neither writes that session back nor hands its cookie out again. */
class StartSessionThatStaysEnded extends StartSession
{
    private const FOUND_AS = 'session_found_as';

    public function __construct(SessionManager $manager)
    {
        parent::__construct(manager: $manager, cacheFactoryResolver: static fn (): Factory => app(Factory::class));
    }

    protected function startSession(Request $request, $session): Session
    {
        $started = parent::startSession(request: $request, session: $session);
        if ($request->cookies->has($started->getName()) && $this->isKept(session: $started, id: $started->getId())) {
            $request->attributes->set(self::FOUND_AS, $started->getId());
        }

        return $started;
    }

    protected function addCookieToResponse(Response $response, Session $session): void
    {
        if (!$this->wasEndedMeanwhile(request: request(), session: $session)) {
            parent::addCookieToResponse(response: $response, session: $session);
        }
    }

    protected function saveSession($request): void
    {
        if (!$this->wasEndedMeanwhile(request: $request, session: $this->manager->driver())) {
            parent::saveSession(request: $request);
        }
    }

    private function wasEndedMeanwhile(Request $request, Session $session): bool
    {
        $foundAs = $request->attributes->get(self::FOUND_AS);

        return $foundAs !== null && $foundAs === $session->getId() && !$this->isKept(session: $session, id: $foundAs);
    }

    private function isKept(Session $session, string $id): bool
    {
        return (string) $session->getHandler()->read($id) !== '';
    }
}
