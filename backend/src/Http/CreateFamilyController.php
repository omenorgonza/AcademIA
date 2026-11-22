<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Access\CreateGuardianFamily;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final readonly class CreateFamilyController
{
    public function __construct(
        private Security $security,
        private CreateGuardianFamily $creator,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser) {
            return new JsonResponse(['error' => 'forbidden'], 403);
        }

        $response = null;
        if (!str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')) {
            $response = new JsonResponse(['error' => 'unsupported_media_type'], 415);
        } else {
            try {
                $data = json_decode($request->getContent(), true, 8, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $data = null;
            }

            if (!is_array($data) || array_keys($data) !== ['displayName']
                || !is_string($data['displayName'])) {
                $response = new JsonResponse(['error' => 'invalid_payload'], 400);
            }
        }

        if ($response !== null) {
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        }

        $session = $request->getSession();
        $expected = $session->get('academia.family_creation_csrf');
        $provided = $request->headers->get('X-Academia-CSRF', '');
        if (!is_string($expected) || strlen($expected) !== 64
            || !is_string($provided) || !hash_equals($expected, $provided)) {
            return new JsonResponse(['error' => 'forbidden'], 403, ['Cache-Control' => 'private, no-store']);
        }

        try {
            $familyId = $this->creator->create($user->getUserIdentifier(), $data['displayName']);
        } catch (\InvalidArgumentException) {
            return new JsonResponse(['error' => 'invalid_alias'], 400, ['Cache-Control' => 'private, no-store']);
        } catch (\DomainException) {
            return new JsonResponse(['error' => 'forbidden'], 403, ['Cache-Control' => 'private, no-store']);
        }

        if ($familyId === null) {
            return new JsonResponse(['error' => 'forbidden'], 403, ['Cache-Control' => 'private, no-store']);
        }

        // A successful mutation invalidates the used CSRF token to prevent replay.
        $session->remove('academia.family_creation_csrf');

        return new JsonResponse(['familyId' => $familyId], 201, ['Cache-Control' => 'private, no-store']);
    }
}
