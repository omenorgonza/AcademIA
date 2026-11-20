<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

use DomainException;
use InvalidArgumentException;

/**
 * Immutable decision to approve or reject a proposed transcription.
 * Authorization of the guardian is enforced by the application layer before calling this domain service.
 */
final readonly class MaterialReview
{
    public function __construct(
        public string $materialId,
        public string $reviewerId,
        public MaterialStatus $decision,
        public string $contentHash,
    ) {
        if (trim($materialId) === '' || trim($reviewerId) === '' || !preg_match('/^[a-f0-9]{64}$/D', $contentHash)) {
            throw new InvalidArgumentException('Review requires material, reviewer and SHA-256 content hash.');
        }

        if ($decision === MaterialStatus::Pending) {
            throw new DomainException('A pending material cannot be recorded as a final review decision.');
        }
    }
}
