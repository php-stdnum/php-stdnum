<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Symfony;

use Attribute;
use DateTimeImmutable;
use Stdnum\RO\Cnp\Enum\Gender;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint;

/**
 * Symfony Validator constraint for Romanian CNPs. Parallel to the
 * Laravel adapter (`Stdnum\RO\Cnp\Laravel\CnpRule`); requires
 * `symfony/validator` in the host project.
 *
 * Empty and null values are skipped — pair with `#[NotBlank]` if
 * the field is required.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class CnpConstraint extends Constraint
{
    public string $message = 'The value is not a valid CNP: {{ reason }}.';

    public string $genderMessage = 'The CNP must encode a {{ expected_gender }} person.';

    public string $minAgeMessage = 'The CNP must encode an age of at least {{ min_age }}.';

    public string $maxAgeMessage = 'The CNP must encode an age of at most {{ max_age }}.';

    #[HasNamedArguments]
    public function __construct(
        public ?int $minAge = null,
        public ?int $maxAge = null,
        public ?Gender $gender = null,
        public ?DateTimeImmutable $now = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }
}
