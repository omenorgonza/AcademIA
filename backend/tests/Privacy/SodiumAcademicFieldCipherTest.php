<?php

declare(strict_types=1);

namespace AcademIA\Tests\Privacy;

use AcademIA\Privacy\SodiumAcademicFieldCipher;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SodiumAcademicFieldCipherTest extends TestCase
{
    private const FAMILY = '00000000-0000-4000-8000-000000000001';
    private const OTHER_FAMILY = '00000000-0000-4000-8000-000000000002';
    private const STUDENT = '00000000-0000-4000-8000-000000000003';
    private const OTHER_STUDENT = '00000000-0000-4000-8000-000000000004';

    public function testRoundtripAndRandomNonceHideRepeatedText(): void
    {
        $cipher = self::cipher();
        $first = $cipher->encrypt('Resultado de prueba — 9/10', self::FAMILY, self::STUDENT, 'assessment_result');
        $second = $cipher->encrypt('Resultado de prueba — 9/10', self::FAMILY, self::STUDENT, 'assessment_result');
        self::assertNotSame($first, $second);
        self::assertStringStartsWith('ac1:key_1:', $first);
        self::assertStringNotContainsString('Resultado de prueba', $first);
        self::assertSame('Resultado de prueba — 9/10', $cipher->decrypt($first, self::FAMILY, self::STUDENT, 'assessment_result'));
        self::assertSame('', $cipher->decrypt($cipher->encrypt('', self::FAMILY, self::STUDENT, 'answer'), self::FAMILY, self::STUDENT, 'answer'));
    }

    public function testCiphertextCannotBeMovedBetweenFamilyStudentOrField(): void
    {
        $cipher = self::cipher();
        $value = $cipher->encrypt('Confidencial', self::FAMILY, self::STUDENT, 'answer');
        foreach ([
            [self::OTHER_FAMILY, self::STUDENT, 'answer'],
            [self::FAMILY, self::OTHER_STUDENT, 'answer'],
            [self::FAMILY, self::STUDENT, 'assessment_result'],
        ] as [$family, $student, $field]) {
            try {
                $cipher->decrypt($value, $family, $student, $field);
                self::fail('Context swap succeeded.');
            } catch (RuntimeException $e) {
                self::assertSame('Academic ciphertext is invalid or unavailable.', $e->getMessage());
            }
        }
    }

    public function testTamperingTruncationAndMissingKeyFailClosed(): void
    {
        $cipher = self::cipher();
        $encoded = $cipher->encrypt('Private', self::FAMILY, self::STUDENT, 'answer');
        $parts = explode(':', $encoded);
        $raw = base64_decode($parts[2], true);
        self::assertIsString($raw);
        $raw[30] = chr(ord($raw[30]) ^ 1);

        foreach ([
            'ac1:key_1:' . base64_encode($raw),
            'ac1:key_1:' . base64_encode('short'),
            'ac1:unknown:' . $parts[2],
            'ac1:key_1:!!!!',
            'ac2:key_1:' . $parts[2],
        ] as $malformed) {
            try {
                $cipher->decrypt($malformed, self::FAMILY, self::STUDENT, 'answer');
                self::fail('Ciphertext tampering succeeded.');
            } catch (RuntimeException $e) {
                self::assertSame('Academic ciphertext is invalid or unavailable.', $e->getMessage());
            }
        }
    }

    public function testRotationKeepsOldDataReadableButUsesOnlyNewKeyForWrites(): void
    {
        $oldKey = base64_encode(str_repeat('a', 32));
        $newKey = base64_encode(str_repeat('b', 32));
        $oldCipher = new SodiumAcademicFieldCipher(['old' => $oldKey], 'old');
        $old = $oldCipher->encrypt('Prior data', self::FAMILY, self::STUDENT, 'answer');
        $rotated = new SodiumAcademicFieldCipher(['old' => $oldKey, 'new' => $newKey], 'new');
        self::assertSame('Prior data', $rotated->decrypt($old, self::FAMILY, self::STUDENT, 'answer'));
        self::assertStringStartsWith('ac1:new:', $rotated->encrypt('New data', self::FAMILY, self::STUDENT, 'answer'));
        $this->expectException(RuntimeException::class);
        $oldCipher->decrypt($rotated->encrypt('New data', self::FAMILY, self::STUDENT, 'answer'), self::FAMILY, self::STUDENT, 'answer');
    }

    public function testRejectsMalformedKeysAndContext(): void
    {
        foreach ([
            [['key_1' => base64_encode('short')], 'key_1'],
            [['key_1' => base64_encode(str_repeat('a', 32))], 'not_found'],
            [['invalid id' => base64_encode(str_repeat('a', 32))], 'invalid id'],
            [[], 'key_1'],
        ] as [$keys, $active]) {
            try {
                new SodiumAcademicFieldCipher($keys, $active);
                self::fail('Malformed keyring accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $cipher = self::cipher();
        $this->expectException(InvalidArgumentException::class);
        $cipher->encrypt('Private', '../other-family', self::STUDENT, 'answer');
    }

    private static function cipher(): SodiumAcademicFieldCipher
    {
        return new SodiumAcademicFieldCipher(['key_1' => base64_encode(str_repeat('a', 32))], 'key_1');
    }
}
