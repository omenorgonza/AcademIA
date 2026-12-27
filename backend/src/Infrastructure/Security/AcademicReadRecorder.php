<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Security;

use AcademIA\Privacy\AccessLog;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** SPEC-032: every successful read of academic data is logged; if logging fails, the data is not sent. */
final readonly class AcademicReadRecorder implements EventSubscriberInterface
{
    // Route => resource. New academic read routes must be added here (StudentPrivacyHttpTest checks them).
    public const ROUTES = [
        'api_list_demo_students' => 'demo_students', 'api_curriculum_list' => 'curriculum',
        'api_activities_collection' => 'activities', 'api_activity_note' => 'activity_note',
        'api_weekly_plan' => 'weekly_plan', 'api_family_resource_access' => 'resource_access',
        'api_guardian_exercises' => 'exercises', 'api_guardian_progress' => 'progress',
        'api_demo_student_export' => 'export', 'api_student_overview' => 'student_overview',
        'api_student_plan' => 'student_plan', 'api_student_exercises' => 'exercises',
        'api_student_progress' => 'progress',
    ];

    public function __construct(
        private TokenStorageInterface $tokens,
        private AccessLog $log,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => ['onResponse', 0]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $resource = self::ROUTES[(string) $request->attributes->get('_route')] ?? null;
        if (!$event->isMainRequest() || $resource === null || !$request->isMethodSafe()
            || !$event->getResponse()->isSuccessful()) {
            return;
        }

        $user = $this->tokens->getToken()?->getUser();
        $attribute = static fn (string $name): ?string => is_string($request->attributes->get($name))
            ? $request->attributes->get($name) : null;
        try {
            $written = !$user instanceof DatabaseUser ? false
                : (in_array('ROLE_STUDENT', $user->getRoles(), true)
                    ? $this->log->recordStudentRead($user->getUserIdentifier(), $resource)
                    : $this->log->recordGuardianRead($user->getUserIdentifier(), (string) $attribute('familyId'),
                        $resource, $attribute('studentId') ?? self::queryStudent($request->query->get('studentId')),
                        $attribute('activityId'), $attribute('resourceId')));
        } catch (\Throwable $failure) {
            // SafeLogger (SPEC-034) keeps only the event name, never the exception text.
            $this->logger->error('Academic access log unavailable.', ['exception' => $failure]);
            $written = false;
        }
        if (!$written) {
            // Fail closed: an unlogged read never reaches the client.
            $event->setResponse(new JsonResponse(
                ['error' => 'access_log_unavailable'], 503, ['Cache-Control' => 'private, no-store'],
            ));
        }
    }

    private static function queryStudent(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
