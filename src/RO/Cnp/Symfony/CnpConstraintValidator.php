<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Symfony;

use Stdnum\Contract\InvalidReason;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Exception\InvalidCnpException;
use Stdnum\Support\Clock;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

/** Like the generic Identifier constraint, violations carry no submitted CNP as their invalid value. */
final class CnpConstraintValidator extends ConstraintValidator
{
    public function validate(#[\SensitiveParameter] mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof CnpConstraint) {
            throw new UnexpectedTypeException($constraint, CnpConstraint::class);
        }

        if ($value === null || $value === '') {
            return;
        }

        if (!is_string($value)) {
            $this->context->buildViolation('This value should be of type {{ type }}.')
                ->setParameter('{{ type }}', 'string')
                ->setInvalidValue(null)
                ->setCode('invalid_type')
                ->addViolation();

            return;
        }

        $reference = Clock::now($constraint->now);
        try {
            $cnp = new Cnp($value, $reference);
        } catch (InvalidCnpException $e) {
            $code = self::reasonCode($e->reason);

            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ reason }}', $code)
                ->setInvalidValue(null)
                ->setCode($code)
                ->addViolation();

            return;
        }

        if ($constraint->gender !== null && $cnp->gender !== $constraint->gender) {
            $this->context->buildViolation($constraint->genderMessage)
                ->setParameter('{{ expected_gender }}', strtolower($constraint->gender->name))
                ->setInvalidValue(null)
                ->setCode('invalid_gender_match')
                ->addViolation();

            return;
        }

        if ($constraint->minAge !== null || $constraint->maxAge !== null) {
            $age = $cnp->getAgeInYears($reference);

            if ($constraint->minAge !== null && $age < $constraint->minAge) {
                $this->context->buildViolation($constraint->minAgeMessage)
                    ->setParameter('{{ min_age }}', (string) $constraint->minAge)
                    ->setInvalidValue(null)
                    ->setCode('min_age')
                    ->addViolation();

                return;
            }

            if ($constraint->maxAge !== null && $age > $constraint->maxAge) {
                $this->context->buildViolation($constraint->maxAgeMessage)
                    ->setParameter('{{ max_age }}', (string) $constraint->maxAge)
                    ->setInvalidValue(null)
                    ->setCode('max_age')
                    ->addViolation();
            }
        }
    }

    /**
     * A stable string code for a validation reason, used as both the violation
     * code and the `{{ reason }}` message parameter. Reason enums are backed
     * enums whose `value` is the machine token (e.g. `invalid_checksum`), but
     * {@see InvalidReason} is only a marker interface — so the code is derived
     * defensively rather than by assuming a `value`.
     */
    private static function reasonCode(InvalidReason $reason): string
    {
        return match (true) {
            $reason instanceof \BackedEnum => (string) $reason->value,
            $reason instanceof \UnitEnum => $reason->name,
            default => '',
        };
    }
}
