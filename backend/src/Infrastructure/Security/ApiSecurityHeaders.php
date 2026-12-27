<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** SPEC-036: API responses are JSON data only; they are never sniffed, framed or sent with a Referer. */
final class ApiSecurityHeaders implements EventSubscriberInterface
{
    public const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'no-referrer',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
    ];

    public static function getSubscribedEvents(): array
    {
        // Low priority: also covers responses replaced by the firewall or the student boundary.
        return [KernelEvents::RESPONSE => ['onResponse', -128]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        if (!$event->isMainRequest() || ($path !== '/api' && !str_starts_with($path, '/api/'))) {
            return;
        }

        foreach (self::HEADERS as $name => $value) {
            $event->getResponse()->headers->set($name, $value);
        }
    }
}
