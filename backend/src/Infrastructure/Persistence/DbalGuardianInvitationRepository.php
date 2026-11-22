<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Access\GuardianInvitationRepository;
use Doctrine\DBAL\Connection;

final readonly class DbalGuardianInvitationRepository implements GuardianInvitationRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function issue(string $actorId, string $familyId, string $email): ?array
    {
        return $this->connection->transactional(function (Connection $db) use ($actorId, $familyId, $email): ?array {
            // Lock the relevant family row, serializing quota checking and invitation creation.
            $family = $db->fetchOne('SELECT id FROM family WHERE id = :family FOR UPDATE', ['family' => $familyId]);
            if ($family === false) {
                return null;
            }

            $issuer = $db->fetchOne(
                "SELECT 1 FROM family_membership m
                 INNER JOIN app_user u ON u.id = m.user_id
                 WHERE m.family_id = :family AND m.user_id = :actor
                   AND m.role = 'guardian' AND m.is_active = TRUE AND u.is_active = TRUE",
                ['family' => $familyId, 'actor' => $actorId],
            );
            if ($issuer === false) {
                return null;
            }

            $self = $db->fetchOne(
                'SELECT 1 FROM app_user WHERE id = :actor AND lower(email) = :email',
                ['actor' => $actorId, 'email' => $email],
            );
            if ($self !== false) {
                return null;
            }

            $count = (int) $db->fetchOne(
                "SELECT count(*) FROM guardian_invitation
                 WHERE family_id = :family AND issuer_id = :actor
                   AND created_at > NOW() - INTERVAL '1 hour'",
                ['family' => $familyId, 'actor' => $actorId],
            );
            if ($count >= 5) {
                throw new \DomainException('Invitation quota exceeded.');
            }

            $secret = bin2hex(random_bytes(32));
            $hash = hash('sha256', $secret);
            $idBytes = random_bytes(16);
            $idBytes[6] = chr((ord($idBytes[6]) & 0x0f) | 0x40);
            $idBytes[8] = chr((ord($idBytes[8]) & 0x3f) | 0x80);
            $hex = bin2hex($idBytes);
            $id = sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4),
                substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));
            $expiresAt = (new \DateTimeImmutable('+48 hours', new \DateTimeZone('UTC')))
                ->format('Y-m-d\TH:i:s\Z');

            $db->executeStatement(
                "INSERT INTO guardian_invitation
                 (id, family_id, issuer_id, invited_email, token_hash, expires_at)
                 VALUES (:id, :family, :actor, :email, :hash, NOW() + INTERVAL '48 hours')",
                ['id' => $id, 'family' => $familyId, 'actor' => $actorId,
                    'email' => $email, 'hash' => $hash],
            );

            return ['token' => $secret, 'expiresAt' => $expiresAt];
        });
    }

    public function accept(string $actorId, string $token): ?string
    {
        $hash = hash('sha256', $token);

        return $this->connection->transactional(function (Connection $db) use ($actorId, $hash): ?string {
            // Lock token row to prevent concurrent accept/replay.
            $row = $db->fetchAssociative(
                "SELECT i.family_id, i.invited_email
                 FROM guardian_invitation i
                 WHERE i.token_hash = :hash AND i.accepted_at IS NULL
                   AND i.expires_at > NOW() FOR UPDATE",
                ['hash' => $hash],
            );
            if ($row === false) {
                return null;
            }

            // This is deliberately an existing-guardian-only flow, not adult verification.
            $eligible = $db->fetchOne(
                "SELECT 1 FROM app_user u
                 INNER JOIN family_membership m ON m.user_id = u.id
                 WHERE u.id = :actor AND u.is_active = TRUE
                   AND lower(u.email) = :email AND m.role = 'guardian'
                   AND m.is_active = TRUE LIMIT 1",
                ['actor' => $actorId, 'email' => $row['invited_email']],
            );
            if ($eligible === false) {
                return null;
            }

            $existing = $db->fetchOne(
                "SELECT 1 FROM family_membership
                 WHERE family_id = :family AND user_id = :actor",
                ['family' => $row['family_id'], 'actor' => $actorId],
            );
            if ($existing !== false) {
                return null; // Never promote a student or reactivate a revoked membership.
            }

            $db->insert('family_membership', [
                'family_id' => $row['family_id'],
                'user_id' => $actorId,
                'role' => 'guardian',
            ]);
            $db->executeStatement(
                'UPDATE guardian_invitation SET accepted_at = NOW()
                 WHERE token_hash = :hash AND accepted_at IS NULL',
                ['hash' => $hash],
            );

            return (string) $row['family_id'];
        });
    }
}
