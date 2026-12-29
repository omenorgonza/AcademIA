<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** SPEC-040 (A-08): absolute and idle session limits, enforced here rather than by PHP's session GC. */
final readonly class SessionLifetimePolicy implements EventSubscriberInterface
{
    public const STARTED_AT = 'academia.session_started_at';
    public const GUARDIAN_MAX = 8 * 3600;
    public const STUDENT_MAX = 2 * 3600;
    // Same value as framework.session.gc_maxlifetime.
    public const IDLE_MAX = 3600;

    public function __construct(private TokenStorageInterface $tokens)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // After the firewall (8), before StudentSessionBoundary (4).
        return [KernelEvents::REQUEST => ['onRequest', 6]];
    }

    /** Called right after every successful login (password or student code). */
    public static function stamp(SessionInterface $session): void
    {
        $session->set(self::STARTED_AT, time());
    }

    public static function expired(SessionInterface $session, bool $student, int $now): bool
    {
        // Reading an attribute starts the session, so the metadata bag below is initialised.
        $started = $session->get(self::STARTED_AT);
        // A session without a stamp (opened before SPEC-040) counts as expired.
        return !is_int($started) || $now - $started >= ($student ? self::STUDENT_MAX : self::GUARDIAN_MAX)
            || $now - $session->getMetadataBag()->getLastUsed() >= self::IDLE_MAX;
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->hasPreviousSession()) {
            return;
        }

        $user = $this->tokens->getToken()?->getUser();
        $session = $request->getSession();
        if (!$user instanceof DatabaseUser
            || !self::expired($session, in_array('ROLE_STUDENT', $user->getRoles(), true), time())) {
            return;
        }

        $this->tokens->setToken(null);
        $session->invalidate();
        $event->setResponse(new JsonResponse(
            ['error' => 'unauthorized'], 401, ['Cache-Control' => 'private, no-store'],
        ));
    }
}
