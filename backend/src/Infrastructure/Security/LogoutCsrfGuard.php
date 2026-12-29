<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Security;

use AcademIA\Http\SessionCsrfTokenController;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** SPEC-040 (A-07): logout needs the session CSRF token that GET /api/auth/me hands out. */
final class LogoutCsrfGuard implements EventSubscriberInterface
{
    public const SESSION_KEY = 'academia.logout_csrf';

    public static function getSubscribedEvents(): array
    {
        // Before the firewall (8), whose logout listener matches the path for any method.
        return [KernelEvents::REQUEST => ['onRequest', 16]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->getPathInfo() !== '/api/auth/logout') {
            return;
        }
        if ($request->hasPreviousSession() && SessionCsrfTokenController::valid($request, self::SESSION_KEY)) {
            return;
        }

        $event->setResponse(new JsonResponse(
            ['error' => 'forbidden'], 403, ['Cache-Control' => 'private, no-store'],
        ));
    }
}
