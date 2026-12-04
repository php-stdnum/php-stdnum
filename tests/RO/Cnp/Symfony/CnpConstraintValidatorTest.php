<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\RO\Cnp\Symfony\CnpConstraint;
use Stdnum\Tests\RO\Cnp\TestVectors;
use Symfony\Component\Validator\Validation;

beforeEach(function (): void {
    if (!class_exists(Validation::class)) {
        $this->markTestSkipped('Symfony Validator not installed; Symfony tests skipped.');
    }
});

function symfonyValidator(): \Symfony\Component\Validator\Validator\ValidatorInterface
{
    return Validation::createValidator();
}

function nowReference(): \DateTimeImmutable
{
    return new \DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new \DateTimeZone('UTC'));
}

it('passes for a valid CNP under default options', function (): void {
    $violations = symfonyValidator()->validate('1850314011238', new CnpConstraint());
    expect($violations)->toHaveCount(0);
});

it('reports invalid_checksum violation', function (): void {
    $violations = symfonyValidator()->validate('1850314011233', new CnpConstraint());
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('invalid_checksum');
});

it('reports invalid_format violation', function (): void {
    $violations = symfonyValidator()->validate('12345', new CnpConstraint());
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('invalid_format');
});

it('reports invalid_county violation', function (): void {
    $violations = symfonyValidator()->validate('1850314001230', new CnpConstraint());
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('invalid_county');
});

it('rejects S=9 NIF by default', function (): void {
    $violations = symfonyValidator()->validate(
        TestVectors::NIF_SPECIMEN,
        new CnpConstraint(now: nowReference()),
    );
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('invalid_gender');
});

it('rejects the NIF specimen — the CNP constraint does not model that identifier', function (): void {
    $violations = symfonyValidator()->validate(
        TestVectors::NIF_SPECIMEN,
        new CnpConstraint(now: nowReference()),
    );
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('invalid_gender');
});

it('fails minAge:18 for just_under_18', function (): void {
    $violations = symfonyValidator()->validate(
        TestVectors::AGE_BOUNDARY_CNPS['just_under_18'],
        new CnpConstraint(minAge: 18, now: nowReference()),
    );
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('min_age');
});

it('passes minAge:18 for 18_exact', function (): void {
    $violations = symfonyValidator()->validate(
        TestVectors::AGE_BOUNDARY_CNPS['18_exact'],
        new CnpConstraint(minAge: 18, maxAge: 18, now: nowReference()),
    );
    expect($violations)->toHaveCount(0);
});

it('applies age limits on the reference calendar day', function (string $day, array $minCodes, array $maxCodes): void {
    $cnp = '5081204401231'; // Synthetic birth on 2008-12-04.
    $now = new DateTimeImmutable($day);
    $validator = symfonyValidator();
    $minimum = $validator->validate($cnp, new CnpConstraint(minAge: 18, now: $now));
    $maximum = $validator->validate($cnp, new CnpConstraint(maxAge: 17, now: $now));

    expect(array_map(fn ($violation) => $violation->getCode(), iterator_to_array($minimum)))->toBe($minCodes)
        ->and(array_map(fn ($violation) => $violation->getCode(), iterator_to_array($maximum)))->toBe($maxCodes);
})->with([
    ['2026-12-04 00:30 Europe/Bucharest', [], ['max_age']],
    ['2026-12-03 23:30 America/New_York', ['min_age'], []],
]);

it('fails maxAge for adult CNP', function (): void {
    // 1850314011238 → born 1985, adult at NOW_REFERENCE_ISO.
    $violations = symfonyValidator()->validate(
        '1850314011238',
        new CnpConstraint(maxAge: 17, now: nowReference()),
    );
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('max_age');
});

it('fails gender:Male for a female CNP', function (): void {
    // 2901105224561 → Female 1990.
    $violations = symfonyValidator()->validate(
        '2901105224561',
        new CnpConstraint(gender: Gender::Male, maxAge: 1, now: nowReference()),
    );
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('invalid_gender_match')
        ->and($violations[0]->getParameters()['{{ expected_gender }}'])->toBe('male');
});

it('skips null value (pair with NotBlank)', function (): void {
    $violations = symfonyValidator()->validate(null, new CnpConstraint());
    expect($violations)->toHaveCount(0);
});

it('skips empty string (pair with NotBlank)', function (): void {
    $violations = symfonyValidator()->validate('', new CnpConstraint());
    expect($violations)->toHaveCount(0);
});

it('reports non-string inputs with a safe type violation', function (mixed $value): void {
    $violations = symfonyValidator()->validate($value, new CnpConstraint());

    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('invalid_type')
        ->and((string) $violations[0]->getMessage())->toBe('This value should be of type string.')
        ->and($violations[0]->getParameters())->toBe(['{{ type }}' => 'string'])
        ->and($violations[0]->getInvalidValue())->toBeNull();
})->with([[12345], [['sample']], [false], [new \stdClass()]]);

it('embeds the reason in the violation message', function (): void {
    $violations = symfonyValidator()->validate('1850314011233', new CnpConstraint());
    expect((string) $violations[0]->getMessage())->toContain('invalid_checksum');
});

it('refuses a constraint for a different validator before inspecting the input', function (): void {
    $validator = new \Stdnum\RO\Cnp\Symfony\CnpConstraintValidator();
    expect(fn () => $validator->validate(null, new \Symfony\Component\Validator\Constraints\NotBlank()))
        ->toThrow(\Symfony\Component\Validator\Exception\UnexpectedTypeException::class);
});
