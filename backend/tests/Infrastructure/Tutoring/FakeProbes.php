<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Tutoring;

use AcademIA\Tutoring\TutorProviderProbeOutcome;

final class FakeProbes implements TutorProviderProbeOutcome
{
    /** @var list<array{string,string,bool}> */
    public array $calls = [];

    public function __construct(private bool $isProbe)
    {
    }

    public function resolve(string $providerKey, string $leaseId, bool $success): bool
    {
        $this->calls[] = [$providerKey, $leaseId, $success];

        return $this->isProbe;
    }
}
