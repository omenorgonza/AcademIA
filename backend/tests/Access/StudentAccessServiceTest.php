<?php

declare(strict_types=1);

namespace AcademIA\Tests\Access;

use AcademIA\Access\StudentAccessRepository;
use AcademIA\Access\StudentAccessService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StudentAccessServiceTest extends TestCase
{
    public function testIssuedCodeIsFormattedAndOnlyItsHashReachesStorage(): void
    {
        $repository = self::fakeRepository(true, 'user');
        $code = (string) (new StudentAccessService($repository))->issue('g', 'f', 's');

        self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}(-[A-HJ-NP-Z2-9]{4}){3}$/D', $code);
        self::assertSame(hash('sha256', str_replace('-', '', $code)), $repository->issuedHash);
    }

    public function testTwoIssuedCodesDiffer(): void
    {
        $service = new StudentAccessService(self::fakeRepository(true, 'user'));

        self::assertNotSame($service->issue('g', 'f', 's'), $service->issue('g', 'f', 's'));
    }

    public function testInaccessibleStudentYieldsNoCode(): void
    {
        self::assertNull((new StudentAccessService(self::fakeRepository(null, null)))->issue('g', 'f', 's'));
    }

    public function testRedeemNormalisesCaseSpacesAndDashes(): void
    {
        $repository = self::fakeRepository(true, 'user-1');

        self::assertSame('user-1', (new StudentAccessService($repository))->redeem(' abcd-efgh jkmn-pq23 '));
        self::assertSame(hash('sha256', 'ABCDEFGHJKMNPQ23'), $repository->redeemedHash);
    }

    /** @return iterable<string,array{string}> */
    public static function malformedCodes(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => ['ABCD-EFGH-JKMN'];
        yield 'too long' => ['ABCD-EFGH-JKMN-PQ23-X'];
        yield 'ambiguous letters' => ['ABCD-EFGH-JKMN-PQIO'];
        yield 'ambiguous digits' => ['ABCD-EFGH-JKMN-PQ01'];
        yield 'sql' => ["' OR 1=1 --ABCDEFGH"];
    }

    #[DataProvider('malformedCodes')]
    public function testMalformedCodeNeverReachesStorage(string $code): void
    {
        $repository = self::fakeRepository(true, 'user');
        try {
            (new StudentAccessService($repository))->redeem($code);
            self::fail('Malformed code accepted.');
        } catch (InvalidArgumentException) {
            self::assertNull($repository->redeemedHash);
        }
    }

    public function testReservedDomainIdentifiesCodeOnlyAccounts(): void
    {
        self::assertTrue(StudentAccessService::isStudentAccountEmail('X@Student-Access.Example.Invalid'));
        self::assertFalse(StudentAccessService::isStudentAccountEmail('guardian@example.invalid'));
        self::assertFalse(StudentAccessService::isStudentAccountEmail('student-access.example.invalid@example.invalid'));
    }

    private static function fakeRepository(?bool $issueResult, ?string $redeemResult): object
    {
        return new class($issueResult, $redeemResult) implements StudentAccessRepository {
            public ?string $issuedHash = null;
            public ?string $redeemedHash = null;

            public function __construct(private ?bool $issueResult, private ?string $redeemResult)
            {
            }

            public function issueCode(string $guardianId, string $familyId, string $studentId, string $codeHash): ?bool
            {
                $this->issuedHash = $codeHash;

                return $this->issueResult;
            }

            public function revoke(string $guardianId, string $familyId, string $studentId): ?bool
            {
                return $this->issueResult;
            }

            public function redeem(string $codeHash): ?string
            {
                $this->redeemedHash = $codeHash;

                return $this->redeemResult;
            }
        };
    }
}
