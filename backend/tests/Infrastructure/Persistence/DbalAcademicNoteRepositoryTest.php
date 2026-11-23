<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalAcademicNoteRepository;
use AcademIA\Privacy\SodiumAcademicFieldCipher;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DbalAcademicNoteRepositoryTest extends TestCase
{
    private const FAMILY = '00000000-0000-4000-8000-000000095001';
    private const OTHER_FAMILY = '00000000-0000-4000-8000-000000095002';
    private const GUARDIAN = '00000000-0000-4000-8000-000000095003';
    private const OTHER_GUARDIAN = '00000000-0000-4000-8000-000000095004';
    private const STUDENT = '00000000-0000-4000-8000-000000095005';
    private const SUBJECT = '00000000-0000-4000-8000-000000095006';
    private const COURSE = '00000000-0000-4000-8000-000000095007';
    private const ACTIVITY = '00000000-0000-4000-8000-000000095008';

    private Connection $db;
    private DbalAcademicNoteRepository $notes;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Database integration unavailable.');
        }

        $this->db = ConnectionFactory::create($url);
        $this->db->beginTransaction();
        $this->db->insert('family', ['id' => self::FAMILY, 'display_name' => 'Synthetic family']);
        $this->db->insert('family', ['id' => self::OTHER_FAMILY, 'display_name' => 'Foreign synthetic family']);

        foreach ([self::GUARDIAN, self::OTHER_GUARDIAN] as $id) {
            $this->db->insert('app_user', [
                'id' => $id, 'email' => $id . '@example.invalid', 'password_hash' => 'synthetic-test-hash',
            ]);
        }
        foreach ([[self::FAMILY, self::GUARDIAN], [self::OTHER_FAMILY, self::OTHER_GUARDIAN]] as [$family, $guardian]) {
            $this->db->insert('family_membership', [
                'family_id' => $family, 'user_id' => $guardian, 'role' => 'guardian',
            ]);
        }

        $this->db->insert('student_profile', [
            'id' => self::STUDENT, 'family_id' => self::FAMILY, 'display_name' => 'Demo 199',
        ]);
        $this->db->insert('demo_student_registration', [
            'student_id' => self::STUDENT, 'family_id' => self::FAMILY, 'guardian_id' => self::GUARDIAN,
        ]);
        $this->db->insert('study_course', [
            'id' => self::COURSE, 'family_id' => self::FAMILY, 'name' => 'Synthetic course',
        ]);
        $this->db->insert('study_subject', [
            'id' => self::SUBJECT, 'family_id' => self::FAMILY,
            'course_id' => self::COURSE, 'name' => 'Synthetic subject',
        ]);
        $this->db->insert('study_enrollment', [
            'family_id' => self::FAMILY, 'subject_id' => self::SUBJECT, 'student_id' => self::STUDENT,
        ]);
        $this->db->insert('study_activity', [
            'id' => self::ACTIVITY, 'family_id' => self::FAMILY, 'subject_id' => self::SUBJECT,
            'student_id' => self::STUDENT, 'kind' => 'assignment',
            'title' => 'Synthetic assignment', 'due_date' => '2027-05-01',
        ]);

        $cipher = new SodiumAcademicFieldCipher(['synthetic' => base64_encode(str_repeat('s', 32))], 'synthetic');
        $this->notes = new DbalAcademicNoteRepository($this->db, $cipher);
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        if (isset($this->db)) {
            $this->db->close();
        }
    }

    public function testEncryptedRoundtripAndUpdateNeverStorePlaintext(): void
    {
        self::assertTrue($this->notes->save(self::GUARDIAN, self::FAMILY, self::ACTIVITY, 'Respuesta de ejemplo 9/10'));
        $first = (string) $this->db->fetchOne('SELECT ciphertext FROM study_private_note');
        self::assertStringStartsWith('ac1:synthetic:', $first);
        self::assertStringNotContainsString('Respuesta de ejemplo', $first);
        self::assertSame('Respuesta de ejemplo 9/10', $this->notes->read(self::GUARDIAN, self::FAMILY, self::ACTIVITY));
        self::assertTrue($this->notes->save(self::GUARDIAN, self::FAMILY, self::ACTIVITY, 'Nota nueva'));
        self::assertSame('Nota nueva', $this->notes->read(self::GUARDIAN, self::FAMILY, self::ACTIVITY));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT count(*) FROM study_private_note'));
        self::assertNotSame($first, $this->db->fetchOne('SELECT ciphertext FROM study_private_note'));
    }

    public function testForeignGuardianAndWrongFamilyCannotAccessOrModify(): void
    {
        self::assertFalse($this->notes->save(self::OTHER_GUARDIAN, self::FAMILY, self::ACTIVITY, 'Forbidden'));
        self::assertFalse($this->notes->save(self::GUARDIAN, self::OTHER_FAMILY, self::ACTIVITY, 'Forbidden'));
        self::assertNull($this->notes->read(self::OTHER_GUARDIAN, self::FAMILY, self::ACTIVITY));
        self::assertNull($this->notes->read(self::GUARDIAN, self::OTHER_FAMILY, self::ACTIVITY));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT count(*) FROM study_private_note'));
    }

    public function testRevokedGuardianCannotReadOrWriteAfterRevocation(): void
    {
        self::assertTrue($this->notes->save(self::GUARDIAN, self::FAMILY, self::ACTIVITY, 'Nota cifrada'));
        $this->db->executeStatement(
            'UPDATE family_membership SET is_active = FALSE WHERE family_id = :family AND user_id = :guardian',
            ['family' => self::FAMILY, 'guardian' => self::GUARDIAN],
        );
        self::assertNull($this->notes->read(self::GUARDIAN, self::FAMILY, self::ACTIVITY));
        self::assertFalse($this->notes->save(self::GUARDIAN, self::FAMILY, self::ACTIVITY, 'Forbidden'));
        self::assertSame('ac1:synthetic:', substr((string) $this->db->fetchOne('SELECT ciphertext FROM study_private_note'), 0, 14));
    }

    public function testTamperedCiphertextFailsClosed(): void
    {
        self::assertTrue($this->notes->save(self::GUARDIAN, self::FAMILY, self::ACTIVITY, 'Test'));
        $original = (string) $this->db->fetchOne('SELECT ciphertext FROM study_private_note');
        $parts = explode(':', $original);
        $raw = base64_decode($parts[2], true);
        self::assertIsString($raw);
        $raw[30] = chr(ord($raw[30]) ^ 1);
        $tampered = $parts[0] . ':' . $parts[1] . ':' . base64_encode($raw);
        $this->db->executeStatement(
            'UPDATE study_private_note SET ciphertext = :ciphertext WHERE family_id = :family',
            ['ciphertext' => $tampered, 'family' => self::FAMILY],
        );
        $this->expectException(RuntimeException::class);
        $this->notes->read(self::GUARDIAN, self::FAMILY, self::ACTIVITY);
    }

    public function testRejectsInvalidAndTooLargeInputs(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->notes->save(self::GUARDIAN, self::FAMILY, self::ACTIVITY, str_repeat('A', 4097));
    }
}
