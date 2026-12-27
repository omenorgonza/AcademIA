<?php

declare(strict_types=1);

namespace AcademIA\Tests\Activities;

use AcademIA\Activities\ActivityNoteService;
use AcademIA\Privacy\AcademicNoteRepository;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActivityNoteServiceTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8027-000000000001';

    private function notes(array &$calls, bool $allowed = true): ActivityNoteService
    {
        $repository = new class($calls, $allowed) implements AcademicNoteRepository {
            public function __construct(private array &$calls, private bool $allowed) {}
            public function save(string $actorId, string $familyId, string $activityId, string $note): bool
            {
                $this->calls[] = $note;
                return $this->allowed;
            }
            public function read(string $actorId, string $familyId, string $activityId): ?string
            {
                return $this->allowed ? 'Nota guardada' : null;
            }
        };

        return new ActivityNoteService($repository);
    }

    public function testSavesTrimmedNoteKeepingLineBreaksAndReportsInaccessible(): void
    {
        $calls = [];
        self::assertTrue($this->notes($calls)->save('guardian', self::UUID, self::UUID,
            ['note' => "  8,5 sobre 10.\nRepasar ecuaciones.  "]));
        self::assertSame(["8,5 sobre 10.\nRepasar ecuaciones."], $calls);
        self::assertSame('Nota guardada', $this->notes($calls)->read('guardian', self::UUID, self::UUID));

        $denied = [];
        self::assertFalse($this->notes($denied, false)->save('guardian', self::UUID, self::UUID, ['note' => 'Bien']));
        self::assertNull($this->notes($denied, false)->read('guardian', self::UUID, self::UUID));
    }

    public function testAcceptsMaximumLengthInCharacters(): void
    {
        $calls = [];
        $note = str_repeat('á', ActivityNoteService::MAX_LENGTH);
        self::assertTrue($this->notes($calls)->save('guardian', self::UUID, self::UUID, ['note' => $note]));
        self::assertSame([$note], $calls);
    }

    #[DataProvider('invalidNotes')]
    public function testRejectsInvalidNoteWithoutTouchingRepository(array $payload): void
    {
        $calls = [];
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->notes($calls)->save('guardian', self::UUID, self::UUID, $payload);
        } finally {
            self::assertSame([], $calls);
        }
    }

    public static function invalidNotes(): iterable
    {
        yield 'empty payload' => [[]];
        yield 'blank' => [['note' => '   ']];
        yield 'too long' => [['note' => str_repeat('a', ActivityNoteService::MAX_LENGTH + 1)]];
        yield 'number' => [['note' => 9]];
        yield 'null' => [['note' => null]];
        yield 'control character' => [['note' => "Bien\x07"]];
        yield 'carriage return' => [['note' => "Bien\r\nHecho"]];
        yield 'extra field' => [['note' => 'Bien', 'studentId' => self::UUID]];
    }
}
