<?php
declare(strict_types=1);
namespace AcademIA\Http;
use Symfony\Component\HttpFoundation\JsonResponse;
final class HealthController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok', 'service' => 'academia-api']);
    }
}
