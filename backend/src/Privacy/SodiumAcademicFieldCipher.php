<?php

declare(strict_types=1);

namespace AcademIA\Privacy;

use InvalidArgumentException;
use RuntimeException;

/**
 * Authenticated encryption for future academic fields; intentionally not wired
 * to persistence until explicit provisioning, migration and access audit exist.
 * Keys must be supplied by a secret manager, never derived from APP_SECRET.
 */
final readonly class SodiumAcademicFieldCipher implements AcademicFieldCipher
{
    private const KEY_ID = '/\A[a-zA-Z0-9_-]{1,32}\z/D';
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/iD';
    private const FIELD = '/\A[a-z][a-z0-9_]{0,63}\z/D';
    private const FORMAT = '/\Aac1:([a-zA-Z0-9_-]{1,32}):([A-Za-z0-9+\/=]+)\z/D';

    /** @var array<string, string> */
    private array $keys;

    /**
     * @param array<string, string> $encodedKeys Base64-encoded independent 32-byte keys by key ID.
     */
    public function __construct(array $encodedKeys, private string $activeKeyId)
    {
        if (!extension_loaded('sodium') || preg_match(self::KEY_ID, $activeKeyId) !== 1
            || $encodedKeys === []) {
            throw new InvalidArgumentException('Invalid academic encryption keyring.');
        }

        $keys = [];
        foreach ($encodedKeys as $id => $base64) {
            if (!is_string($id) || preg_match(self::KEY_ID, $id) !== 1 || !is_string($base64)) {
                throw new InvalidArgumentException('Invalid academic encryption keyring.');
            }
            $decoded = base64_decode($base64, true);
            if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES
                || base64_encode($decoded) !== $base64) {
                throw new InvalidArgumentException('Invalid academic encryption keyring.');
            }
            $keys[$id] = $decoded;
        }
        if (!isset($keys[$activeKeyId])) {
            throw new InvalidArgumentException('Active academic encryption key is missing.');
        }
        $this->keys = $keys;
    }

    public function encrypt(string $plaintext, string $familyId, string $studentId, string $field): string
    {
        $aad = self::context($familyId, $studentId, $field);
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            $plaintext, $aad, $nonce, $this->keys[$this->activeKeyId],
        );

        return 'ac1:' . $this->activeKeyId . ':' . base64_encode($nonce . $ciphertext);
    }

    public function decrypt(string $envelope, string $familyId, string $studentId, string $field): string
    {
        $aad = self::context($familyId, $studentId, $field);
        if (preg_match(self::FORMAT, $envelope, $matches) !== 1 || !isset($this->keys[$matches[1]])) {
            throw new RuntimeException('Academic ciphertext is invalid or unavailable.');
        }
        $raw = base64_decode($matches[2], true);
        $nonceLength = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if ($raw === false || base64_encode($raw) !== $matches[2]
            || strlen($raw) < $nonceLength + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES) {
            throw new RuntimeException('Academic ciphertext is invalid or unavailable.');
        }
        $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($raw, $nonceLength), $aad, substr($raw, 0, $nonceLength), $this->keys[$matches[1]],
        );
        if ($plaintext === false) {
            throw new RuntimeException('Academic ciphertext is invalid or unavailable.');
        }

        return $plaintext;
    }

    private static function context(string $familyId, string $studentId, string $field): string
    {
        if (preg_match(self::UUID, $familyId) !== 1 || preg_match(self::UUID, $studentId) !== 1
            || preg_match(self::FIELD, $field) !== 1) {
            throw new InvalidArgumentException('Invalid academic encryption context.');
        }

        // Explicit lengths avoid ambiguity from concatenated identifiers.
        return 'academia.academic-field.v1|' . strtolower($familyId) . '|' . strtolower($studentId) . '|' . $field;
    }
}
