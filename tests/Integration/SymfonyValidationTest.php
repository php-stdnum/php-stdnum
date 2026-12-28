<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\ReasonCode;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Symfony\CnpConstraint;
use Stdnum\Semantic\EncodedSex;
use Stdnum\Semantic\PersonalRequirements;
use Stdnum\Symfony\DependencyInjection\StdnumExtension;
use Stdnum\Symfony\Validator\Identifier;
use Stdnum\Symfony\Validator\IdentifierValidator;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;
use Stdnum\Tests\RO\Cnp\TestVectors;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validation;

beforeEach(function (): void {
    if (! class_exists(Validation::class)) {
        $this->markTestSkipped('Optional Symfony Validator component is absent.');
    }
});

it('provides the generic Symfony constraint and validator', function (): void {
    expect(class_exists(Identifier::class))->toBeTrue()
        ->and(class_exists(IdentifierValidator::class))->toBeTrue();
});

it('covers exactly the registered Symfony fixture population', function (): void {
    expect(array_keys(IdentifierSamples::all()))->toEqualCanonicalizing(array_column(Registry::all(), 'class'));
});

it('validates every registered type through the real standalone Symfony component', function (string $class, array $sample): void {
    $validator = Validation::createValidator();
    $constraint = new Identifier(type: $class, now: IdentifierSamples::now());
    $codec = new IdentifierCodec($class, now: IdentifierSamples::now());

    foreach ([$sample['valid'], $sample['normalized'], $codec->parse($sample['valid'])] as $value) {
        expect($validator->validate($value, $constraint))->toHaveCount(0);
    }

    $violations = $validator->validate($sample['invalid'], $constraint);
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe(ReasonCode::for($codec->check($sample['invalid'])))
        ->and($violations[0]->getInvalidValue())->toBeNull()
        ->and($violations[0]->getCause())->toBeNull()
        ->and((string) $violations[0]->getMessage())->not->toContain($sample['invalid']);
})->with(function (): iterable {
    foreach (IdentifierSamples::all() as $class => $sample) {
        yield $class => [$class, $sample];
    }
});

it('honours all native exceptional parser options in Symfony', function (): void {
    $validator = Validation::createValidator();
    $count = 0;
    foreach (IdentifierSamples::exceptional() as $sample) {
        expect($validator->validate($sample['value'], new Identifier(
            type: $sample['class'],
            options: $sample['options'],
            now: IdentifierSamples::now(),
        )))->toHaveCount(0);
        $count++;
    }
    expect($count)->toBe(22);
    expect($validator->validate('131052-900W', new Identifier(type: 'fi.hetu')))->toHaveCount(1);
});

it('forwards the reference instant through all temporal Symfony parser seams', function (): void {
    $validator = Validation::createValidator();
    $count = 0;
    foreach (IdentifierSamples::temporal() as $sample) {
        $beforeBirth = new DateTimeImmutable($sample['birth'].' UTC');
        $beforeBirth = $beforeBirth->modify('-1 day');
        $violations = $validator->validate($sample['value'], new Identifier(type: $sample['class'], now: $beforeBirth));
        expect($violations)->toHaveCount(1)
            ->and($violations[0]->getCode())->toBe('invalid_date');
        $count++;
    }
    expect($count)->toBe(26);
});

it('skips exactly null and empty string while preserving host requiredness', function (): void {
    $validator = Validation::createValidator();
    foreach ([null, ''] as $value) {
        expect($validator->validate($value, new Identifier(type: 'ro.vat')))->toHaveCount(0)
            ->and($validator->validate($value, [new NotBlank(), new Identifier(type: 'ro.vat')]))->toHaveCount(1);
    }
    expect($validator->validate(' ', new Identifier(type: 'ro.vat')))->toHaveCount(1);
});

it('rejects wrong PHP types without coercion and with safe slots', function (mixed $value): void {
    $violations = Validation::createValidator()->validate($value, new Identifier(type: 'ro.vat'));
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('invalid_type')
        ->and($violations[0]->getInvalidValue())->toBeNull()
        ->and($violations[0]->getParameters())->not->toHaveKey('{{ value }}');
})->with([
    'integer' => [11111110], 'float' => [11111110.0], 'boolean' => [false],
    'array' => [['secret' => '11111110']], 'arbitrary object' => [new stdClass()],
]);

it('never calls arbitrary Stringable code', function (): void {
    $value = new class () implements Stringable {
        public function __toString(): string
        {
            throw new LogicException('Stringable conversion must not execute.');
        }
    };
    $violations = Validation::createValidator()->validate($value, new Identifier(type: 'ro.vat'));
    expect($violations[0]->getCode())->toBe('invalid_type');
});

it('distinguishes another registered object even when its characters are accepted', function (): void {
    $value = new \Stdnum\SK\Rc('7103194175', IdentifierSamples::now());
    $validator = Validation::createValidator();
    expect($validator->validate('7103194175', new Identifier(type: 'cz.rc', now: IdentifierSamples::now())))->toHaveCount(0);
    $violations = $validator->validate($value, new Identifier(type: 'cz.rc', now: IdentifierSamples::now()));
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getCode())->toBe('wrong_identifier_type')
        ->and($violations[0]->getInvalidValue())->toBeNull();
});

it('revalidates matching objects under the configured artificial-number and time policies', function (): void {
    $validator = Validation::createValidator();
    $artificial = new \Stdnum\FI\Hetu('131052-900W', allowArtificial: true);
    expect($validator->validate($artificial, new Identifier(type: 'fi.hetu')))->toHaveCount(1)
        ->and($validator->validate($artificial, new Identifier(type: 'fi.hetu', options: ['allowArtificial' => true])))->toHaveCount(0);
    $cnp = new Cnp(IdentifierSamples::all()[Cnp::class]['valid'], IdentifierSamples::now());
    $violations = $validator->validate($cnp, new Identifier(type: 'ro.cnp', now: new DateTimeImmutable('1980-01-01 UTC')));
    expect($violations[0]->getCode())->toBe('invalid_date');
});

it('separates unsupported classes and resource refusals from malformed identifiers', function (): void {
    $validator = Validation::createValidator();
    $unsupported = $validator->validate('99912310997', new Identifier(type: 'lt.asmens_kodas'));
    $large = $validator->validate(str_repeat('7', 129), new Identifier(type: 'ro.vat'));
    expect($unsupported[0]->getCode())->toBe('unsupported_identifier_class')
        ->and($large[0]->getCode())->toBe('input_too_large')
        ->and($large[0]->getInvalidValue())->toBeNull();
});

it('refuses configuration errors before optional input can skip validation', function (): void {
    expect(fn () => new Identifier(type: 'ro.cui'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Identifier(type: 'ro.vat', options: ['unknown' => true]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Identifier(type: 'fi.hetu', options: ['allowArtificial' => 'yes']))->toThrow(InvalidArgumentException::class);
});

it('preserves repeatable attribute metadata groups payload and safe custom messages', function (): void {
    $dto = new class () {
        #[Identifier(type: 'ro.vat', groups: ['registration'], payload: ['purpose' => 'billing'])]
        #[Identifier(type: 'ro.vat', groups: ['other'], message: 'Custom identifier failure.')]
        public mixed $number = 'invalid-private-value';
    };
    $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    expect($validator->validate($dto))->toHaveCount(0);
    $violations = $validator->validate($dto, groups: ['registration']);
    expect($violations)->toHaveCount(1)
        ->and($violations[0]->getConstraint()->payload)->toBe(['purpose' => 'billing'])
        ->and($violations[0]->getPropertyPath())->toBe('number')
        ->and($violations[0]->getInvalidValue())->toBeNull();
    expect((string) $validator->validate($dto, groups: ['other'])[0]->getMessage())->toBe('Custom identifier failure.');
});

it('stops every use of the removed CNP constraint with its replacement', function (): void {
    $replacement = 'Stdnum\Symfony\Validator\Identifier and the type "ro.cnp"';
    $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    $property = new class () {
        #[CnpConstraint(minAge: 18)]
        public ?string $cnp = null;
    };
    $promoted = new class () {
        public function __construct(#[CnpConstraint] public ?string $cnp = null)
        {
        }
    };
    foreach ([$property, $promoted] as $dto) {
        // The second call would accept everything if the first had left empty metadata behind.
        foreach ([IdentifierSamples::all()[Cnp::class]['valid'], 'malformed', '', null] as $value) {
            $dto->cnp = $value;
            expect(fn () => $validator->validate($dto))->toThrow(LogicException::class, $replacement);
        }
    }
    expect(fn () => new CnpConstraint(minAge: 18))->toThrow(LogicException::class, $replacement);
});

it('translates injected catalogue outcomes once and preserves explicit message translation', function (): void {
    $translator = new \Symfony\Component\Translation\Translator('ro');
    $translator->addLoader('array', new \Symfony\Component\Translation\Loader\ArrayLoader());
    $translator->addResource('array', [
        'stdnum.types.ro.vat.invalid_checksum' => 'Application supplied wording.',
        'Application supplied wording.' => 'Unexpected second translation.',
        'custom.identifier' => 'Explicit application translation.',
    ], 'ro', 'validators');
    $factory = new \Symfony\Component\Validator\ConstraintValidatorFactory([
        IdentifierValidator::class => new IdentifierValidator(translator: $translator),
    ]);
    $validator = Validation::createValidatorBuilder()->setTranslator($translator)->setConstraintValidatorFactory($factory)->getValidator();
    $violations = $validator->validate('11111111', new Identifier(type: 'ro.vat'));
    expect((string) $violations[0]->getMessage())->toBe('Application supplied wording.')
        ->and($violations[0]->getCode())->toBe('invalid_checksum');
    expect((string) $validator->validate('11111111', new Identifier(type: 'ro.vat', message: 'custom.identifier'))[0]->getMessage())
        ->toBe('Explicit application translation.');
});

it('registers exactly one constraint validator with or without the optional features', function (array $configuration): void {
    $container = new ContainerBuilder();
    (new StdnumExtension())->load([$configuration], $container);
    expect($container->findTaggedServiceIds('validator.constraint_validator'))->toBe([IdentifierValidator::class => [[]]]);
})->with([
    'defaults' => [[]],
    'validation only' => [['forms' => false, 'serializer' => ['enabled' => false], 'doctrine' => ['enabled' => false]]],
]);

it('allows validation and forms to be disabled without registering optional services', function (): void {
    $container = new ContainerBuilder();
    $before = $container->getDefinitions();
    (new StdnumExtension())->load([['validation' => false, 'forms' => false]], $container);
    expect($container->hasDefinition(IdentifierValidator::class))->toBeFalse()
        ->and($container->getDefinitions())->toBe($before);
});

it('rejects the other ASIC register object even when the digits are identical', function (): void {
    $validator = Validation::createValidator();
    foreach ([[Stdnum\AU\Acn::class, Stdnum\AU\Arbn::class], [Stdnum\AU\Arbn::class, Stdnum\AU\Acn::class]] as [$selected, $other]) {
        $constraint = new Identifier(type: $selected);
        expect($validator->validate($selected::parse('010000003'), $constraint))->toHaveCount(0)
            ->and($validator->validate($other::parse('010000003'), $constraint))->toHaveCount(1);
    }
});

it('preserves Symfony groups, optional fields and safe reasons with personal requirements', function (): void {
    $validator = Validation::createValidator();
    $at = new DateTimeImmutable('2023-02-28 23:59 -10:00');
    $requirements = new Stdnum\Semantic\PersonalRequirements($at, minAge: 23);
    $rule = new Identifier('pl.pesel', groups: ['review'], requirements: $requirements);
    $raw = '00222901536';
    expect($validator->validate($raw, $rule))->toHaveCount(0)
        ->and(fn () => new Identifier('pl.pesel', options: ['now' => $at], now: $at, requirements: $requirements))->toThrow(InvalidArgumentException::class);
    foreach ([null, '', '55030148659'] as $allowed) {
        expect($validator->validate($allowed, $rule, ['review']))->toHaveCount(0);
    }
    foreach ([[$raw, 'requirement_mismatch'], ['00222901537', 'invalid_checksum'], ['10410212711', 'invalid_date'], [false, 'invalid_type']] as [$input, $code]) {
        $violations = $validator->validate($input, $rule, ['review']);
        expect($violations)->toHaveCount(1)
            ->and($violations[0]->getCode())->toBe($code)
            ->and($violations[0]->getInvalidValue())->toBeNull()
            ->and($violations[0]->getCause())->toBeNull()
            ->and($violations[0]->getMessage())->not->toContain($raw);
    }
    $artificial = new Identifier('fi.hetu', ['allowArtificial' => true], requirements: $requirements);
    $violation = $validator->validate('131052-900W', $artificial)[0];
    expect($violation->getCode())->toBe('requirement_unavailable')
        ->and($violation->getMessage())->toBe('The identifier does not provide enough information to determine whether the requirement is met.');
    $custom = new Identifier('pl.pesel', message: 'Please review.', requirements: $requirements);
    expect($validator->validate($raw, $custom)[0]->getMessage())->toBe('Please review.');
});

it('keeps a fixed reference across metadata restoration and accepts a fresh policy on each call', function (): void {
    $validator = Validation::createValidator();
    $constraint = static fn (string $day): Identifier => new Identifier(
        type: 'pl.pesel',
        requirements: new Stdnum\Semantic\PersonalRequirements(new DateTimeImmutable($day), minAge: 23),
    );
    $before = unserialize(serialize($constraint('2023-02-28 23:59 -10:00')));
    $on = $constraint('2023-03-01 00:01 +14:00');
    $raw = Stdnum\Tests\PL\Pesel\TestVectors::LEAP_2000_FEB29;

    expect($validator->validate($raw, $before)[0]->getCode())->toBe('requirement_mismatch')
        ->and($validator->validate($raw, $on))->toHaveCount(0)
        ->and($validator->validate($raw, $before)[0]->getCode())->toBe('requirement_mismatch');
});

it('compares a requirement without its own day with the reference of the constraint', function (string $type, string $value, string $day, bool $adult): void {
    $validator = Validation::createValidator();
    foreach ([[new PersonalRequirements(minAge: 18), $adult], [new PersonalRequirements(maxAge: 17), ! $adult]] as [$requirements, $met]) {
        $violations = $validator->validate($value, new Identifier($type, now: new DateTimeImmutable($day), requirements: $requirements));
        expect(array_map(fn ($violation) => $violation->getCode(), iterator_to_array($violations)))->toBe($met ? [] : ['requirement_mismatch']);
    }
})->with([
    // Synthetic births on 2008-12-04 and 2005-03-18.
    ['ro.cnp', '5081204401231', '2026-12-04 00:30 Europe/Bucharest', true],
    ['ro.cnp', '5081204401231', '2026-12-03 23:30 America/New_York', false],
    ['pl.pesel', '05231808427', '2023-03-18 00:30 Europe/Warsaw', true],
    ['pl.pesel', '05231808427', '2023-03-17 23:30 America/New_York', false],
]);

it('compares the sex that a CNP encodes with the required one', function (string $value, EncodedSex $encoded): void {
    $validator = Validation::createValidator();
    foreach (EncodedSex::cases() as $required) {
        $violations = $validator->validate($value, new Identifier('ro.cnp', requirements: new PersonalRequirements(sex: $required)));
        expect(array_map(fn ($violation) => $violation->getCode(), iterator_to_array($violations)))->toBe($required === $encoded ? [] : ['requirement_mismatch']);
    }
})->with([
    ['1850314011238', EncodedSex::Male],
    ['2901105224561', EncodedSex::Female],
]);

it('judges a parsed CNP like its text on the day of the validation', function (): void {
    $validator = Validation::createValidator();
    // The most recent possible birth is in 1927 before 18 April 2027 and in 2027 from that day.
    $value = TestVectors::FOREIGN_RESIDENT_BOUNDARY['S=7 YY=27'];
    $days = ['2026-06-15' => ['requirement_mismatch'], '2027-06-15' => []];
    $requirements = new PersonalRequirements(maxAge: 17, allowInferredBirthDate: true);
    foreach ($days as $day => $codes) {
        $constraint = new Identifier('ro.cnp', now: new DateTimeImmutable($day.' UTC'), requirements: $requirements);
        foreach ([$value, ...array_map(fn (string $parsed): Cnp => new Cnp($value, new DateTimeImmutable($parsed.' UTC')), array_keys($days))] as $input) {
            $violations = $validator->validate($input, $constraint);
            expect(array_map(fn ($violation) => $violation->getCode(), iterator_to_array($violations)))->toBe($codes);
        }
    }
    $pesel = new Stdnum\PL\Pesel\Pesel(Stdnum\Tests\PL\Pesel\TestVectors::LEAP_2000_FEB29);
    expect($validator->validate($pesel, new Identifier('ro.cnp'))[0]->getCode())->toBe('wrong_identifier_type');
});

it('decides an age limit by an inferred century only on request', function (): void {
    $dto = new class () {
        #[Identifier('ro.cnp', now: new DateTimeImmutable('2026-06-15 UTC'), groups: ['strict'], requirements: new PersonalRequirements(minAge: 18))]
        #[Identifier('ro.cnp', now: new DateTimeImmutable('2026-06-15 UTC'), groups: ['inferred'], requirements: new PersonalRequirements(minAge: 18, allowInferredBirthDate: true))]
        public string $cnp;
    };
    $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    // Births in 2026 or 1926: the convention of the library prefers 2026.
    $dto->cnp = TestVectors::FOREIGN_RESIDENT_BOUNDARY['S=7 YY=26'];
    foreach (['strict' => 'requirement_unavailable', 'inferred' => 'requirement_mismatch'] as $group => $code) {
        $violations = $validator->validate($dto, groups: [$group]);
        expect($violations)->toHaveCount(1)
            ->and($violations[0]->getCode())->toBe($code)
            ->and($violations[0]->getInvalidValue())->toBeNull()
            ->and($violations[0]->getCause())->toBeNull()
            ->and($violations[0]->getParameters())->toBe([])
            ->and((string) $violations)->not->toContain($dto->cnp);
    }
    // 2085 is in the future, so 1985 is the only possible year.
    $dto->cnp = '7850418122001';
    expect($validator->validate($dto, groups: ['strict', 'inferred']))->toHaveCount(0);
});

it('refuses cached validation metadata of a type that is not registered', function (): void {
    $cached = str_replace('"ro.vat"', '"ro.old"', serialize(new Identifier('ro.vat')));

    expect(static fn () => unserialize($cached))->toThrow(InvalidArgumentException::class);
});

it('restores requirements that predate the choice of an inferred birth date as strict', function (): void {
    // Serialized by v0.5.1 for new PersonalRequirements(new DateTimeImmutable('2026-06-15 UTC'), minAge: 18).
    $name = "\0Stdnum\\Semantic\\PersonalRequirements\0";
    $cached = unserialize('O:36:"Stdnum\Semantic\PersonalRequirements":5:{'
        .'s:40:"'.$name.'at";O:17:"DateTimeImmutable":3:{s:4:"date";s:26:"2026-06-15 00:00:00.000000";s:13:"timezone_type";i:3;s:8:"timezone";s:3:"UTC";}'
        .'s:44:"'.$name.'minAge";i:18;s:44:"'.$name.'maxAge";N;s:47:"'.$name.'birthDate";N;s:41:"'.$name.'sex";N;}');
    $constraint = new Identifier('ro.cnp', now: new DateTimeImmutable('2026-06-15 UTC'), requirements: $cached);
    $validator = Validation::createValidator();

    expect($validator->validate(TestVectors::FOREIGN_RESIDENT_BOUNDARY['S=7 YY=26'], $constraint)[0]->getCode())->toBe('requirement_unavailable')
        ->and($validator->validate(TestVectors::AGE_BOUNDARY_CNPS['just_under_18'], $constraint)[0]->getCode())->toBe('requirement_mismatch')
        ->and($validator->validate(TestVectors::AGE_BOUNDARY_CNPS['18_exact'], $constraint))->toHaveCount(0);
});

it('restores cached validation metadata that predates personal requirements', function (): void {
    // The old constraint has no requirements property in the serialized map.
    $legacy = new Identifier('ro.vat', groups: ['review']);
    unset($legacy->requirements);
    $cached = unserialize(serialize($legacy));
    $validator = Validation::createValidator();

    expect($cached->requirements)->toBeNull()
        ->and($validator->validate('11111111', $cached))->toHaveCount(0)
        ->and($validator->validate('11111111', $cached, ['review'])[0]->getCode())->toBe('invalid_checksum');
});

it('keeps the migration guard visible to the Symfony constraint filter', function (): void {
    $dto = new class () {
        #[CnpConstraint]
        public string $legacy = 'malformed';

        #[MissingCnpConstraint]
        public string $missing = 'malformed';
    };
    foreach (['legacy' => 1, 'missing' => 0] as $property => $expected) {
        $reflection = new ReflectionProperty($dto, $property);
        expect($reflection->getAttributes())->toHaveCount(1)
            ->and($reflection->getAttributes(\Symfony\Component\Validator\Constraint::class, ReflectionAttribute::IS_INSTANCEOF))->toHaveCount($expected);
    }
    $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    expect(fn () => $validator->getMetadataFor($dto))->toThrow(LogicException::class, 'CnpConstraint no longer validates');
});

it('protects arguments in traces of the CNP migration exception', function (): void {
    $previous = ini_set('zend.exception_ignore_args', '0');
    try {
        new CnpConstraint('synthetic marker', message: 'synthetic marker');
        $this->fail('The old constraint must fail during construction.');
    } catch (LogicException $exception) {
        $arguments = $exception->getTrace()[0]['args'];
        expect($exception->getMessage())->not->toContain('synthetic marker')
            ->and($arguments)->toHaveCount(2)
            ->and($arguments[0])->toBeInstanceOf(SensitiveParameterValue::class)
            ->and($arguments['message'])->toBeInstanceOf(SensitiveParameterValue::class);
    } finally {
        ini_set('zend.exception_ignore_args', $previous);
    }
});
