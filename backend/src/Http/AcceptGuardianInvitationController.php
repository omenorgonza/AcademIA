<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Access\GuardianInvitationService;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final readonly class AcceptGuardianInvitationController
{
    public function __construct(private Security $security, private GuardianInvitationService $invitations)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser) {
            return new JsonResponse(['error' => 'forbidden'], 403);
        }

        $session = $request->getSession();
        $expected = $session->get('academia.guardian_invitation_csrf');
        $provided = $request->headers->get('X-Academia-CSRF', '');
        if (!is_string($expected) || !is_string($provided)
            || strlen($expected) !== 64 || !hash_equals($expected, $provided)) {
            return new JsonResponse(['error' => 'forbidden'], 403, ['Cache-Control' => 'private, no-store']);
        }

        if (!str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')) {
            return new JsonResponse(['error' => 'unsupported_media_type'], 415);
        }

        try {
            $data = json_decode($request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        if (!is_array($data) || array_keys($data) !== ['invitationToken'] || !is_string($data['invitationToken'])) {
            return new JsonResponse(['error' => 'invalid_payload'], 400);
        }

        try {
            $familyId = $this->invitations->accept($user->getUserIdentifier(), $data['invitationToken']);
        } catch (\InvalidArgumentException) {
            return new JsonResponse(['error' => 'invalid_payload'], 400);
        }
        if ($familyId === null) {
            return new JsonResponse(['error' => 'not_found'], 404, ['Cache-Control' => 'private, no-store']);
        }

        $session->remove('academia.guardian_invitation_csrf');

        return new JsonResponse(['familyId' => $familyId], 200, ['Cache-Control' => 'private, no-store']);
    }
}
