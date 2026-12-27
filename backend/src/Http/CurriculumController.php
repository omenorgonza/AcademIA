<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Curriculum\CurriculumHasDependencies;
use AcademIA\Curriculum\CurriculumService;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final readonly class CurriculumController
{
    public function __construct(
        private Security $security,
        private CurriculumService $curriculum,
    ) {
    }

    public function __invoke(Request $request, string $familyId, ?string $kind = null, ?string $id = null): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $answer = static fn (int $status, string $error): JsonResponse =>
            new JsonResponse(['error' => $error], $status, $headers);

        $actor = $this->security->getUser();
        // No personal data or non-synthetic students until parental consent is verifiable.
        if (!$actor instanceof DatabaseUser
            || !in_array(getenv('APP_ENV'), ['dev', 'test'], true)
            || getenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS') !== 'yes') {
            return $answer(404, 'not_found');
        }
        $actorId = $actor->getUserIdentifier();

        if ($request->isMethod('GET')) {
            $snapshot = $this->curriculum->list($actorId, $familyId);
            return $snapshot === null ? $answer(404, 'not_found')
                : new JsonResponse($snapshot, 200, $headers);
        }

        $session = $request->getSession();
        $expected = $session->get('academia.curriculum_csrf');
        $provided = $request->headers->get('X-Academia-CSRF', '');
        if (!is_string($expected) || strlen($expected) !== 64
            || !is_string($provided) || !hash_equals($expected, $provided)) {
            return $answer(403, 'forbidden');
        }

        if ($kind === null) {
            return $answer(404, 'not_found');
        }
        $data = [];
        if (!$request->isMethod('DELETE')) {
            if (!str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')) {
                return $answer(415, 'unsupported_media_type');
            }
            try {
                $data = json_decode($request->getContent(), true, 8, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $data = null;
            }
            if (!is_array($data)) {
                return $answer(400, 'invalid_payload');
            }
        }

        try {
            $result = match (true) {
                $request->isMethod('POST') => $this->curriculum->create($actorId, $familyId, $kind, $data),
                $id === null => null,
                $request->isMethod('PATCH') => $this->curriculum->update($actorId, $familyId, $kind, $id, $data),
                default => $this->curriculum->delete($actorId, $familyId, $kind, $id),
            };
        } catch (\InvalidArgumentException) {
            return $answer(400, 'invalid_payload');
        } catch (CurriculumHasDependencies) {
            return $answer(409, 'has_dependencies');
        } catch (\DomainException) {
            return $answer(409, 'already_enrolled');
        }
        if ($result === null) {
            return $answer(404, 'not_found');
        }
        $session->remove('academia.curriculum_csrf');
        return is_string($result) ? new JsonResponse(['id' => $result], 201, $headers)
            : new JsonResponse(['id' => $id], 200, $headers);
    }
}
