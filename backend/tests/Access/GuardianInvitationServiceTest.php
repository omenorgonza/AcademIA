<?php

declare(strict_types=1);

namespace AcademIA\Tests\Access;

use AcademIA\Access\GuardianInvitationRepository;
use AcademIA\Access\GuardianInvitationService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GuardianInvitationServiceTest extends TestCase
{
    public function testNormalizesEmailAndReturnsRepositoryResult(): void
    {
        $calls = [];
        $repository = new class($calls) implements GuardianInvitationRepository {
            public function __construct(private array &$calls)
            {
            }

            public function issue(string $actorId, string $familyId, string $email): ?array
            {
                $this->calls[] = [$actorId, $familyId, $email];
                return ['token' => str_repeat('a', 64), 'expiresAt' => '2026-11-24T12:00:00Z'];
            }

            public function accept(string $actorId, string $token): ?string
            {
                $this->calls[] = [$actorId, $token];
                return 'family-id';
            }
        };

        $service = new GuardianInvitationService($repository);
        $family = '00000000-0000-4000-8000-000000000713';
        self::assertCount(2, $service->issue('guardian-1', $family, '  ADULT@EXAMPLE.INVALID ') ?? []);
        self::assertSame($family, $calls[0][1]);
        self::assertSame('adult@example.invalid', $calls[0][2]);
        self::assertSame('family-id', $service->accept('guardian-2', str_repeat('a', 64)));
        self::assertSame('guardian-2', $calls[1][0]);
    }

    #[DataProvider('invalidInput')]
    public function testRejectsInvalidIssueArguments(string $family, string $email): void
    {
        $repository = new class implements GuardianInvitationRepository {
            public function issue(string $actorId, string $familyId, string $email): ?array
            {
                throw new \LogicException('Must not call repository');
            }
            public function accept(string $actorId, string $token): ?string
            {
                return null;
            }
        };
        $this->expectException(InvalidArgumentException::class);
        (new GuardianInvitationService($repository))->issue('guardian-1', $family, $email);
    }

    public static function invalidInput(): iterable
    {
        yield ['bad-uuid', 'adult@example.invalid'];
        yield ['00000000-0000-4000-8000-000000000713', 'bad-email'];
        yield ['00000000-0000-4000-8000-000000000713', str_repeat('x', 300) . '@x.com'];
    }

    public function testRejectsBadTokenWithoutHittingStorage(): void
    {
        $repository = new class implements GuardianInvitationRepository {
            public function issue(string $actorId, string $familyId, string $email): ?array { return null; }
            public function accept(string $actorId, string $token): ?string
            {
                throw new \LogicException('Must not call repository');
            }
        };
        $this->expectException(InvalidArgumentException::class);
        (new GuardianInvitationService($repository))->accept('guardian-2', 'bad');
    }
}
