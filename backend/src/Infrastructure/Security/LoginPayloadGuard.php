<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Validate credential bounds before the Symfony json_login authenticator.
 * In particular, never pass a >72-byte password to bcrypt (which truncates it).
 */
final class LoginPayloadGuard implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 16]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if ($request->getPathInfo() !== '/api/auth/login' || $request->getMethod() !== 'POST') {
            return;
        }

        $type = strtolower((string) $request->headers->get('Content-Type', ''));
        if (!preg_match('/^application\/json(?:\s*;|\s*$)/', $type)) {
            $event->setResponse(new JsonResponse(['error' => 'invalid_request'], 415));

            return;
        }

        $body = $request->getContent();
        if (strlen($body) > 4096) {
            $event->setResponse(new JsonResponse(['error' => 'invalid_request'], 400));

            return;
        }

        try {
            $fields = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $fields = null;
        }

        $email = is_array($fields) ? ($fields['email'] ?? null) : null;
        $password = is_array($fields) ? ($fields['password'] ?? null) : null;

        if (!is_string($email) || strlen($email) > 254
            || filter_var(strtolower(trim($email)), FILTER_VALIDATE_EMAIL) === false
            || !is_string($password) || strlen($password) < 12 || strlen($password) > 72
        ) {
            $event->setResponse(new JsonResponse(['error' => 'invalid_request'], 400));
        }
    }
}
