<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\InputTypeException;
use Stdnum\Integration\ReasonCode;
use Stdnum\InvalidNumberException;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Enum\InvalidCnpReason;
use Stdnum\Tests\Contract\InvalidInputs;

enum CodecUnitReason implements InvalidReason
{
    case Example;
}

enum CodecIntegerReason: int implements InvalidReason
{
    case Example = 7;
}


it('parses checks and revalidates the entire registered integration population', function (): void {
    $now = new DateTimeImmutable('2026-06-15T12:00:00Z');
    $count = 0;
    foreach (Registry::all() as $entry) {
        $class = $entry['class'];
        $sample = InvalidInputs::SAMPLES[$class];
        $codec = new IdentifierCodec($class, now: $now);
        $object = $codec->parse($sample);
        expect($object::class)->toBe($class)
            ->and($codec->class)->toBe($class)
            ->and($codec->id)->toBe(Registry::idFor($class))
            ->and($codec->check($sample))->toBeNull()
            ->and($codec->parse($object)->compact())->toBe($object->compact())
            ->and($codec->check('#'))->not->toBeNull();
        $count++;
    }
    expect($count)->toBe(count(InvalidInputs::SAMPLES));
});

it('preserves native invalid-number exceptions and typed reasons', function (): void {
    $codec = new IdentifierCodec('ro.cnp');
    expect(fn () => $codec->parse('#'))->toThrow(InvalidNumberException::class)
        ->and($codec->check('#'))->toBe(InvalidCnpReason::InvalidFormat)
        ->and($codec->check(str_repeat('9', 129)))->toBe(InputRejection::TooLarge);
});

it('rejects wrong PHP and object types without coercion or input retention', function (): void {
    $codec = new IdentifierCodec('ro.vat');
    foreach ([null, 11111110, 1.5, false, ['11111110'], new class () implements Stringable {
        public function __toString(): string
        {
            throw new LogicException('must not stringify');
        }
    }] as $value) {
        try {
            $codec->parse($value);
            test()->fail('wrong type accepted');
        } catch (InputTypeException $e) {
            expect($e->reason)->toBe('invalid_type')->and($e->getPrevious())->toBeNull()
                ->and(property_exists($e, 'value'))->toBeFalse();
        }
    }
    $counterfeit = new class () implements Validator {
        public function value(): string
        {
            throw new LogicException('must not inspect');
        }
        public function compact(): string
        {
            throw new LogicException('must not inspect');
        }
    };
    try {
        $codec->parse($counterfeit);
        test()->fail('counterfeit validator accepted');
    } catch (InputTypeException $e) {
        expect($e->reason)->toBe('invalid_type');
    }
    $object = \Stdnum\ES\Dni::parse('12345678Z');
    try {
        (new IdentifierCodec('es.vat'))->parse($object);
        test()->fail('different identifier object accepted');
    } catch (InputTypeException $e) {
        expect($e->reason)->toBe('wrong_identifier_type')
            ->and(str_contains($e->getMessage(), '12345678'))->toBeFalse();
    }
});

it('validates only named options against the allowlisted native parser', function (): void {
    foreach ([['value' => '#'], ['unknown' => true], [true], ['now' => '2026-06-15'], ['allowArtificial' => 1], ['allowArtificial' => fn () => true]] as $options) {
        expect(fn () => new IdentifierCodec('fi.hetu', $options))->toThrow(InvalidArgumentException::class);
    }
    $callbackClock = new class ('2026-06-15') extends DateTimeImmutable {
        public function __invoke(): void
        {
            throw new LogicException('must not invoke');
        }
    };
    expect(fn () => new IdentifierCodec('fi.hetu', ['now' => $callbackClock]))->toThrow(InvalidArgumentException::class);
    expect(fn () => new IdentifierCodec('ro.vat', ['now' => new DateTimeImmutable('2026-06-15')]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new IdentifierCodec('fi.hetu', ['now' => new DateTimeImmutable('2026-06-15')], new DateTimeImmutable('2026-06-16')))->toThrow(InvalidArgumentException::class);
});

it('forwards native policy options and revalidates matching objects under that policy', function (): void {
    // Existing hand-constructed artificial-range vector in FI TestVectors.
    $artificial = '131052-900W';
    $permissive = new IdentifierCodec('fi.hetu', ['allowArtificial' => true]);
    $strict = new IdentifierCodec('fi.hetu');
    $object = $permissive->parse($artificial);
    expect($permissive->check($artificial))->toBeNull()
        ->and($strict->check($artificial))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(fn () => $strict->parse($object))->toThrow(InvalidNumberException::class);

    $tax = (new IdentifierCodec('de.steuernummer'))->parse('2866081508157');
    $elster = new IdentifierCodec('de.steuernummer', ['policy' => \Stdnum\DE\SteuernummerPolicy::Elster2026Checksum]);
    expect($elster->check('2866081508156'))->toBeNull()
        ->and($elster->check($tax->compact()))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(fn () => $elster->parse($tax))->toThrow(InvalidNumberException::class);
});

it('forwards the reference clock without retaining the parsed input', function (): void {
    $sample = InvalidInputs::SAMPLES[\Stdnum\RO\Cnp\Cnp::class];
    $earlier = new IdentifierCodec('ro.cnp', now: new DateTimeImmutable('1985-03-26T12:00:00Z'));
    $later = new IdentifierCodec('ro.cnp', now: new DateTimeImmutable('2026-06-15T12:00:00Z'));
    expect($earlier->check($sample))->toBe(InvalidCnpReason::InvalidDate)
        ->and($later->check($sample))->toBeNull()
        ->and(fn () => $earlier->parse($later->parse($sample)))->toThrow(InvalidNumberException::class)
        ->and(json_encode(get_mangled_object_vars($later), JSON_THROW_ON_ERROR))->not->toContain($sample);

    $earlyRic = new IdentifierCodec('cn.ric', ['now' => new DateTimeImmutable('1890-01-01')]);
    expect($earlyRic->check('000000200002290002'))->toBe(GenericInvalidReason::InvalidDate)
        ->and($earlyRic->parse('000000991231001')->compact())->toBe('000000991231001');
});

it('maps every current reason safely while preserving machine-readable codes', function (): void {
    foreach ([...GenericInvalidReason::cases(), ...InvalidCnpReason::cases(), ...InputRejection::cases()] as $reason) {
        expect(ReasonCode::for($reason))->toBe($reason->value)
            ->and(ReasonCode::messageKey($reason->value))->toBe($reason->value);
    }
    $marker = new class () implements InvalidReason {};
    expect(ReasonCode::for($marker))->toBe('invalid_identifier')
        ->and(ReasonCode::messageKey('hostile.input'))->toBe('invalid_identifier')
        ->and(ReasonCode::messageKey('invalid_type'))->toBe('invalid_type')
        ->and(ReasonCode::messageKey('wrong_identifier_type'))->toBe('wrong_identifier_type')
        ->and(ReasonCode::for(CodecUnitReason::Example))->toBe('Example')
        ->and(ReasonCode::for(CodecIntegerReason::Example))->toBe('7')
        ->and(ReasonCode::messageKey(ReasonCode::for(CodecUnitReason::Example)))->toBe('invalid_identifier');
});


it('redacts input-bearing codec parameters even when PHP records exception arguments', function (): void {
    $before = ini_set('zend.exception_ignore_args', '0');
    try {
        $sample = InvalidInputs::SAMPLES[\Stdnum\ES\Dni::class];
        try {
            new IdentifierCodec('fi.hetu', ['value' => $sample]);
            test()->fail('value override accepted');
        } catch (InvalidArgumentException $e) {
            $constructors = array_filter($e->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? null) === IdentifierCodec::class && ($frame['function'] ?? null) === '__construct');
            expect($constructors)->toHaveCount(1);
            foreach ($constructors as $frame) {
                expect($frame['args'][1])->toBeInstanceOf(SensitiveParameterValue::class);
            }
        }
        foreach ([$sample.'#', [new IdentifierCodec('es.vat'), \Stdnum\ES\Dni::parse($sample)]] as $input) {
            try {
                if (is_array($input)) {
                    $input[0]->parse($input[1]);
                } else {
                    (new IdentifierCodec('es.dni'))->parse($input);
                }
                test()->fail('expected identifier failure');
            } catch (InvalidNumberException|InputTypeException $e) {
                $frames = array_filter($e->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? null) === IdentifierCodec::class && ($frame['function'] ?? null) === 'parse');
                expect($frames)->toHaveCount(1);
                foreach ($frames as $frame) {
                    expect($frame['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $before);
    }
});

it('rejects callback-shaped options without autoloading their class targets', function (): void {
    new IdentifierCodec('fi.hetu'); // Configuration loads only the selected native parser before observing options.
    $attempts = [];
    $rejected = 0;
    $loader = static function (string $class) use (&$attempts): void {
        $attempts[] = $class;
    };
    spl_autoload_register($loader, true, true);
    try {
        foreach (['Untrusted\\Target::run', ['Untrusted\\Target', 'run']] as $callback) {
            try {
                new IdentifierCodec('fi.hetu', ['now' => $callback]);
            } catch (InvalidArgumentException) {
                $rejected++;
            }
        }
    } finally {
        spl_autoload_unregister($loader);
    }
    expect($rejected)->toBe(2)->and($attempts)->toBe([]);
});

it('keeps ASIC register identity even when ACN and ARBN carry matching digits', function (): void {
    foreach ([[Stdnum\AU\Acn::class, Stdnum\AU\Arbn::class], [Stdnum\AU\Arbn::class, Stdnum\AU\Acn::class]] as [$selected, $other]) {
        $codec = new IdentifierCodec($selected);
        $matching = $selected::parse('010000003');
        $foreign = $other::parse('010000003');
        expect($codec->parse('010000003')::class)->toBe($selected)
            ->and($codec->parse($matching)::class)->toBe($selected)
            ->and($matching->compact())->toBe($foreign->compact())
            ->and(fn () => $codec->parse($foreign))->toThrow(InputTypeException::class);
    }
});
