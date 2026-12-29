<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

/** Return a terminal JSON response; never fall through to an unconfigured controller. */
final class JsonLoginSuccessHandler implements AuthenticationSuccessHandlerInterface
{
    public function onAuthenticationSuccess(Request $request, TokenInterface $token): ?Response
    {
        // SPEC-040: the absolute session lifetime starts at login.
        SessionLifetimePolicy::stamp($request->getSession());

        return new JsonResponse(['authenticated' => true]);
    }
}
