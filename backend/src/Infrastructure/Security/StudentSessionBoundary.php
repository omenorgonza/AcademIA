<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** Default-deny for code-only student sessions: only the student API is reachable. */
final readonly class StudentSessionBoundary implements EventSubscriberInterface
{
    private const ALLOWED = ['/api/health', '/api/auth/me', '/api/auth/logout', '/api/auth/student-csrf'];

    public function __construct(private TokenStorageInterface $tokens)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // After the firewall (priority 8), before the controller.
        return [KernelEvents::REQUEST => ['onRequest', 4]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->hasPreviousSession()) {
            return;
        }

        $path = $request->getPathInfo();
        if (in_array($path, self::ALLOWED, true) || str_starts_with($path, '/api/student/')) {
            return;
        }

        $user = $this->tokens->getToken()?->getUser();
        if ($user instanceof DatabaseUser && in_array('ROLE_STUDENT', $user->getRoles(), true)) {
            $event->setResponse(new JsonResponse(
                ['error' => 'not_found'], 404, ['Cache-Control' => 'private, no-store'],
            ));
        }
    }
}
