<?php

declare(strict_types=1);

namespace AcademIA\Tests\Privacy;

use AcademIA\Privacy\StudentDataRepository;
use AcademIA\Privacy\StudentDataService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StudentDataServiceTest extends TestCase
{
    private const FAMILY = '00000000-0000-4000-8032-000000000011';
    private const STUDENT = '00000000-0000-4000-8032-000000000021';

    /** @var \ArrayObject<int,list<mixed>> repository calls */
    private \ArrayObject $calls;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calls = new \ArrayObject();
    }

    public function testExportAndErasureUseLowercaseIdsAndTheTypedAlias(): void
    {
        $service = $this->privacyService();
        self::assertSame(['format' => 'x'], $service->export('guardian', strtoupper(self::FAMILY), self::STUDENT));
        self::assertTrue($service->erase('guardian', self::FAMILY, strtoupper(self::STUDENT), ['confirm' => 'Demo 7']));

        self::assertSame([['export', 'guardian', self::FAMILY, self::STUDENT],
            ['erase', 'guardian', self::FAMILY, self::STUDENT, 'Demo 7']], $this->calls->getArrayCopy());
    }

    public function testMalformedTargetsNeverReachStorage(): void
    {
        $service = $this->privacyService();
        self::assertNull($service->export('guardian', '../x', self::STUDENT));
        self::assertNull($service->export('guardian', self::FAMILY, self::STUDENT . ' '));
        self::assertNull($service->erase('guardian', self::FAMILY, 'bad', ['confirm' => 'Demo 7']));
        self::assertSame([], $this->calls->getArrayCopy());
    }

    /** @return iterable<string,array{array<mixed>}> */
    public static function invalidConfirmations(): iterable
    {
        yield 'empty' => [[]];
        yield 'list' => [['Demo 7']];
        yield 'real name' => [['confirm' => 'Nombre real']];
        yield 'padded' => [['confirm' => ' Demo 7']];
        yield 'not a string' => [['confirm' => 7]];
        yield 'extra key' => [['confirm' => 'Demo 7', 'studentId' => self::STUDENT]];
        yield 'zero' => [['confirm' => 'Demo 0']];
    }

    /** @param array<mixed> $input */
    #[DataProvider('invalidConfirmations')]
    public function testErasureNeedsExactlyAConfirmationAlias(array $input): void
    {
        try {
            $this->privacyService()->erase('guardian', self::FAMILY, self::STUDENT, $input);
            self::fail('Invalid confirmation accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame([], $this->calls->getArrayCopy());
        }
    }

    private function privacyService(): StudentDataService
    {
        return new StudentDataService(new class ($this->calls) implements StudentDataRepository {
            /** @param \ArrayObject<int,list<mixed>> $calls */
            public function __construct(private \ArrayObject $calls)
            {
            }

            public function exportForGuardian(string $actorId, string $familyId, string $studentId): ?array
            {
                $this->calls[] = ['export', $actorId, $familyId, $studentId];

                return ['format' => 'x'];
            }

            public function eraseForGuardian(string $actorId, string $familyId, string $studentId, string $alias): ?bool
            {
                $this->calls[] = ['erase', $actorId, $familyId, $studentId, $alias];

                return true;
            }
        });
    }
}
