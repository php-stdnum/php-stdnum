<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration\SymfonyApplication;

use Stdnum\RO\Cnp\Cnp;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class PriorityNormalizer implements NormalizerInterface
{
    public function normalize(mixed $object, ?string $format = null, array $context = []): string
    {
        return 'application-policy';
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Cnp;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [Cnp::class => true];
    }
}
