<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Activities\ActivityNoteService;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/** SPEC-027: read and replace the guardian's encrypted note of one activity. */
#[AsController]
final readonly class ActivityNoteController
{
    public function __construct(private Security $security, private ActivityNoteService $notes)
    {
    }

    public function __invoke(Request $request, string $familyId, string $activityId): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $fail = static fn (int $status, string $message): JsonResponse =>
            new JsonResponse(['error' => $message], $status, $headers);

        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser
            || !in_array(getenv('APP_ENV'), ['dev', 'test'], true)
            || getenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS') !== 'yes') {
            return $fail(404, 'not_found');
        }
        $actorId = $user->getUserIdentifier();

        try {
            if ($request->isMethod('GET')) {
                $note = $this->notes->read($actorId, $familyId, $activityId);
                return $note === null ? $fail(404, 'not_found')
                    : new JsonResponse(['note' => $note], 200, $headers);
            }

            $session = $request->getSession();
            $expected = $session->get('academia.activity_csrf');
            $provided = $request->headers->get('X-Academia-CSRF', '');
            if (!is_string($expected) || strlen($expected) !== 64
                || !is_string($provided) || !hash_equals($expected, $provided)) {
                return $fail(403, 'forbidden');
            }
            if (!str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')) {
                return $fail(415, 'unsupported_media_type');
            }
            try {
                $data = json_decode($request->getContent(), true, 4, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $data = null;
            }
            if (!is_array($data) || array_is_list($data)) {
                return $fail(400, 'invalid_payload');
            }

            if (!$this->notes->save($actorId, $familyId, $activityId, $data)) {
                return $fail(404, 'not_found');
            }
            $session->remove('academia.activity_csrf');
            return new JsonResponse(['id' => $activityId], 200, $headers);
        } catch (\InvalidArgumentException) {
            return $fail(400, 'invalid_payload');
        } catch (\RuntimeException) {
            // Missing/wrong key or tampered ciphertext: fail closed without echoing anything.
            return $fail(503, 'note_unavailable');
        }
    }
}
