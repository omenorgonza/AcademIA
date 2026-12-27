<?php

declare(strict_types=1);

namespace AcademIA\Tests\Progress;

use AcademIA\Progress\ProgressRepository;
use AcademIA\Progress\ProgressService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProgressServiceTest extends TestCase
{
    private const FAMILY = '00000000-0000-4000-8030-000000000011';
    private const STUDENT = '00000000-0000-4000-8030-000000000021';
    private const EXERCISE = '00000000-0000-4000-8030-000000000061';

    /** @var \ArrayObject<int,list<mixed>>|null repository calls, shared by every fake of one test */
    private ?\ArrayObject $log = null;

    public function testStudentSummaryNeverIncludesGuardianNotes(): void
    {
        $student = $this->service()->forStudent('student-user');
        $guardian = $this->service()->forGuardian('guardian', strtoupper(self::FAMILY), self::STUDENT);

        self::assertArrayNotHasKey('withNote', $student['activities']);
        self::assertSame(1, $guardian['activities']['withNote']);
        self::assertSame(['guardianFacts', 'guardian', self::FAMILY, self::STUDENT], $this->calls()[1]);
        self::assertSame(1, $student['exercises']['answered']);
    }

    public function testDeniedOrMalformedTargetsReturnNullWithoutTouchingStorage(): void
    {
        self::assertNull($this->service(denied: true)->forStudent('nobody'));
        self::assertNull($this->service(denied: true)->forGuardian('guardian', self::FAMILY, self::STUDENT));
        self::assertCount(2, $this->calls());
        $this->log = null;
        self::assertNull($this->service()->forGuardian('guardian', '../x', self::STUDENT));
        self::assertNull($this->service()->review('guardian', self::FAMILY, self::STUDENT, 'bad', ['decision' => 'confirmed']));
        self::assertSame([], $this->calls());
    }

    public function testReviewPassesTrimmedCommentAndLowercaseIds(): void
    {
        $service = $this->service();
        self::assertSame('review-id', $service->review('guardian', self::FAMILY, strtoupper(self::STUDENT), self::EXERCISE,
            ['comment' => "  Tu ejemplo es correcto.\nRevisa el porqué.  ", 'decision' => 'overridden']));
        self::assertSame('review-id', $service->review('guardian', self::FAMILY, self::STUDENT, self::EXERCISE,
            ['decision' => 'confirmed']));

        self::assertSame(['saveReview', 'guardian', self::FAMILY, self::STUDENT, self::EXERCISE, 'overridden',
            "Tu ejemplo es correcto.\nRevisa el porqué."], $this->calls()[0]);
        self::assertSame([null, 'confirmed'], [$this->calls()[1][6], $this->calls()[1][5]]);
    }

    /** @return iterable<string,array{array<string,mixed>}> */
    public static function invalidReviews(): iterable
    {
        yield 'empty' => [[]];
        yield 'unknown decision' => [['decision' => 'graded']];
        yield 'score smuggled in' => [['decision' => 'confirmed', 'score' => 10]];
        yield 'override without comment' => [['decision' => 'overridden']];
        yield 'blank comment' => [['decision' => 'overridden', 'comment' => '   ']];
        yield 'long comment' => [['decision' => 'confirmed', 'comment' => str_repeat('a', 501)]];
        yield 'control character' => [['decision' => 'confirmed', 'comment' => "Hola\x07"]];
        yield 'carriage return' => [['decision' => 'confirmed', 'comment' => "Hola\r\nadiós"]];
        yield 'non-string comment' => [['decision' => 'confirmed', 'comment' => 7]];
        yield 'null comment' => [['decision' => 'confirmed', 'comment' => null]];
        yield 'student id in body' => [['decision' => 'confirmed', 'studentId' => self::STUDENT]];
        yield 'invalid UTF-8' => [['decision' => 'confirmed', 'comment' => "\xC3\x28"]];
    }

    /** @param array<string,mixed> $input */
    #[DataProvider('invalidReviews')]
    public function testReviewInputIsStrict(array $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->service()->review('guardian', self::FAMILY, self::STUDENT, self::EXERCISE, $input);
        } finally {
            self::assertSame([], $this->calls());
        }
    }

    /** @return list<list<mixed>> */
    private function calls(): array
    {
        return $this->log?->getArrayCopy() ?? [];
    }

    private function service(bool $denied = false): ProgressService
    {
        $facts = $denied ? null : [
            'exercises' => [['topicId' => 't', 'topicName' => 'Fracciones', 'subjectName' => 'Mates', 'status' => 'answered',
                'answeredOn' => '2027-03-01', 'criteria' => [true], 'review' => null]],
            'activities' => [['kind' => 'exam', 'status' => 'pending', 'hasNote' => true]],
        ];
        $this->log ??= new \ArrayObject();

        return new ProgressService(new class ($facts, $this->log) implements ProgressRepository {
            /** @param \ArrayObject<int,list<mixed>> $calls */
            public function __construct(private ?array $facts, private \ArrayObject $calls)
            {
            }

            public function studentFacts(string $studentUserId): ?array
            {
                $this->calls[] = ['studentFacts', $studentUserId];

                return $this->facts;
            }

            public function guardianFacts(string $actorId, string $familyId, string $studentId): ?array
            {
                $this->calls[] = ['guardianFacts', $actorId, $familyId, $studentId];

                return $this->facts;
            }

            public function saveReview(
                string $actorId, string $familyId, string $studentId, string $exerciseId, string $decision, ?string $comment,
            ): ?string {
                $this->calls[] = ['saveReview', $actorId, $familyId, $studentId, $exerciseId, $decision, $comment];

                return 'review-id';
            }
        });
    }
}
