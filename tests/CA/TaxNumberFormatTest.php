<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\CA\InvalidItnException;
use Stdnum\CA\InvalidTtnException;
use Stdnum\CA\Itn;
use Stdnum\CA\ItnFormat;
use Stdnum\CA\Sin;
use Stdnum\CA\Ttn;
use Stdnum\CA\TtnFormat;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Tests\CA\Itn\TestVectors as ItnVectors;
use Stdnum\Tests\CA\Ttn\TestVectors as TtnVectors;
use Stdnum\Verification\ExistenceVerifiable;

dataset('CRA format-only personal tax types', [
    'ITN' => [Itn::class, ItnFormat::class, InvalidItnException::class, 'ca.itn', '080000000'],
    'TTN' => [Ttn::class, TtnFormat::class, InvalidTtnException::class, 'ca.ttn', '010000000'],
]);

dataset('CRA personal tax lexical positives', function (): array {
    $rows = [];
    foreach ([Itn::class => ItnVectors::VALID, Ttn::class => TtnVectors::VALID] as $class => $vectors) {
        foreach ($vectors as $label => $row) {
            $rows[$class.' '.$label] = [$class, ...$row];
        }
    }

    return $rows;
});

dataset('CRA personal tax lexical negatives', function (): array {
    $rows = [];
    foreach ([Itn::class => [InvalidItnException::class, ItnVectors::INVALID], Ttn::class => [InvalidTtnException::class, TtnVectors::INVALID]] as $class => [$exception, $vectors]) {
        foreach ($vectors as $label => $row) {
            $rows[$class.' '.$label] = [$class, $exception, ...$row];
        }
    }

    return $rows;
});

dataset('CRA personal tax complete two-digit prefixes', function (): array {
    $rows = [];
    // Independent source whitelists; neither table reads production code.
    foreach ([Itn::class => ['08', '09'], Ttn::class => ['01', '03']] as $class => $accepted) {
        foreach (range(0, 99) as $prefix) {
            $text = sprintf('%02d', $prefix);
            $rows[$class.' prefix '.$text] = [$class, $text.'0000000', in_array($text, $accepted, true) ? null : GenericInvalidReason::InvalidComponent];
        }
    }

    return $rows;
});

it('exposes the exact CRA format-only personal tax capability', function (string $class, string $format, string $exception, string $id): void {
    expect(class_exists($class))->toBeTrue();
    expect(class_exists($exception))->toBeTrue()->and(enum_exists($format))->toBeTrue();
    $reflection = new ReflectionClass($class);
    expect($reflection->isFinal())->toBeTrue()->and($reflection->isReadOnly())->toBeTrue();
    foreach ([Validator::class, Detectable::class, Fakeable::class, Formattable::class, JsonSerializable::class, Stringable::class] as $contract) {
        expect($reflection->implementsInterface($contract))->toBeTrue();
    }
    foreach ([SemanticExtractor::class, NationalVatNumber::class, ExistenceVerifiable::class] as $contract) {
        expect($reflection->implementsInterface($contract))->toBeFalse();
    }
    foreach (['verify', 'getGender', 'getBirthDate', 'getAge', 'getExpiryDate', 'getStatus', 'fromNationalNumber'] as $method) {
        expect($reflection->hasMethod($method))->toBeFalse();
    }
    expect($class::corroboration())->toBe([])
        ->and(is_subclass_of($exception, InvalidNumberException::class))->toBeTrue()
        ->and(method_exists($exception, 'invalidChecksum'))->toBeFalse();
    $metadata = $reflection->getAttributes(NumberType::class)[0]->newInstance();
    expect($metadata->id)->toBe($id)->and($metadata->iso)->toBe(Iso::CA)
        ->and($metadata->kind)->toBe(Kind::Person)->and($metadata->kinds())->toBe([Kind::Person, Kind::Tax]);
    expect(array_map(static fn (UnitEnum $case): string => $case->name, $format::cases()))->toBe(['Raw', 'Masked']);
})->with('CRA format-only personal tax types');

it('preserves each source-qualified personal tax format and every zero through Tier-0', function (string $class, string $input, string $canonical, string $masked): void {
    expect(class_exists($class))->toBeTrue();
    expect($class::check($input))->toBeNull()->and($class::isValid($input))->toBeTrue();
    $format = $class.'Format';
    $tried = $class::tryParse($input);
    expect($tried)->toBeInstanceOf($class);
    foreach ([new $class($input), $class::parse($input), $tried] as $value) {
        expect($value->value)->toBe($canonical)->and($value->value())->toBe($canonical)
            ->and($value->compact())->toBe($canonical)->and((string) $value)->toBe($canonical)
            ->and($value->jsonSerialize())->toBe($canonical)
            ->and(json_encode($value, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($value->format())->toBe($canonical)->and($value->format($format::Raw))->toBe($canonical)
            ->and($value->format($format::Masked))->toBe($masked);
    }
})->with('CRA personal tax lexical positives');

it('reports exact personal tax reason precedence and the bounded original input', function (string $class, string $exception, string $input, InvalidReason $reason): void {
    expect(class_exists($class))->toBeTrue();
    expect($class::check($input))->toBe($reason)->and($class::isValid($input))->toBeFalse()
        ->and($class::tryParse($input))->toBeNull();
    foreach ([static fn () => new $class($input), static fn () => $class::parse($input)] as $call) {
        try {
            $call();
            test()->fail('A malformed personal tax format must throw its exact typed exception.');
        } catch (InvalidNumberException $error) {
            expect($error::class)->toBe($exception)->and($error->reason)->toBe($reason)->and($error->value)->toBe($input);
        }
    }
})->with('CRA personal tax lexical negatives');

it('examines every CRA two-digit personal tax prefix without extra serial rules', function (string $class, string $input, ?InvalidReason $expected): void {
    expect(class_exists($class))->toBeTrue();
    expect($class::check($input))->toBe($expected)->and($class::isValid($input))->toBe($expected === null);
})->with('CRA personal tax complete two-digit prefixes');

it('bounds original personal tax input before trim characters width or prefix', function (string $class, string $format, string $exception, string $id, string $valid): void {
    expect(class_exists($class))->toBeTrue();
    foreach ([str_repeat(' ', 120).$valid, str_repeat('0', 129), str_repeat('X', 129), str_repeat("\000", 129)] as $input) {
        expect(strlen($input))->toBe(129)->and($class::check($input))->toBe(InputRejection::TooLarge)
            ->and($class::tryParse($input))->toBeNull()->and($class::isValid($input))->toBeFalse();
        try {
            $class::parse($input);
            test()->fail('Over-bound original personal tax input must be refused.');
        } catch (InvalidNumberException $error) {
            expect($error::class)->toBe($exception)->and($error->reason)->toBe(InputRejection::TooLarge)
                ->and($error->value)->toBe(substr($input, 0, 8).'…'.substr($input, -8).' (len 129)');
        }
    }
    $boundary = str_repeat(' ', 119).$valid;
    expect(strlen($boundary))->toBe(128)->and($class::parse($boundary)->value())->toBe($valid);
    expect($class::check(str_repeat('0', 128)))->toBe(GenericInvalidReason::InvalidLength)
        ->and($class::check(str_repeat('X', 128)))->toBe(GenericInvalidReason::InvalidFormat);
})->with('CRA format-only personal tax types');

it('trims only the six outer ASCII whitespace bytes for personal tax formats', function (string $class, string $format, string $exception, string $id, string $valid): void {
    expect(class_exists($class))->toBeTrue();
    foreach ([" ", "\t", "\n", "\r", "\v", "\f"] as $byte) {
        expect($class::parse($byte.$valid.$byte)->value())->toBe($valid);
        expect($class::check(substr($valid, 0, 3).$byte.substr($valid, 3)))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (["\000", "\x1c", "\x7f", "\u{00A0}", "\u{2003}"] as $forbidden) {
        expect($class::check($forbidden.$valid.$forbidden))->toBe(GenericInvalidReason::InvalidFormat);
    }
})->with('CRA format-only personal tax types');

it('accepts suffix digit changes throughout the personal tax lexical domain', function (string $class, string $format, string $exception, string $id, string $valid): void {
    expect(class_exists($class))->toBeTrue();
    foreach (range(2, 8) as $position) {
        foreach (range(0, 9) as $digit) {
            $input = substr_replace($valid, (string) $digit, $position, 1);
            expect($class::check($input))->toBeNull()->and($class::parse($input)->value())->toBe($input);
        }
    }
})->with('CRA format-only personal tax types');

it('keeps the personal tax API non-temporal and protects every input and selector parameter', function (string $class, string $format, string $exception): void {
    expect(class_exists($class))->toBeTrue();
    foreach (['__construct', 'parse', 'tryParse', 'check', 'isValid'] as $method) {
        $parameters = (new ReflectionMethod($class, $method))->getParameters();
        expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['value']);
        expect((string) $parameters[0]->getType())->toBe('string')
            ->and($parameters[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    expect((new ReflectionMethod($class, 'format'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    foreach (['invalidFormat', 'invalidLength', 'invalidComponent', 'inputTooLarge', 'forInput'] as $method) {
        expect((new ReflectionMethod($exception, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
})->with('CRA format-only personal tax types');

it('rejects integer personal tax inputs without implicit padding', function (string $class): void {
    expect(class_exists($class))->toBeTrue();
    foreach (['parse', 'tryParse', 'check', 'isValid'] as $method) {
        expect(static fn () => $class::$method(80000000))->toThrow(TypeError::class);
    }
    expect(static fn () => new $class(80000000))->toThrow(TypeError::class);
})->with('CRA format-only personal tax types');

it('protects raw personal tax exception and TypeError traces and fixed messages', function (string $class, string $format, string $exception, string $id, string $valid): void {
    expect(class_exists($class))->toBeTrue();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $needle = $valid.'-private';
    $assertSafe = static function (Throwable $error) use ($needle): void {
        expect($error->getMessage())->not->toContain($needle);
        foreach ($error->getTrace() as $frame) {
            if (! isset($frame['class']) || ! str_starts_with($frame['class'], 'Stdnum\\')) {
                continue;
            }
            $walk = static function (mixed $argument) use (&$walk, $needle): void {
                if ($argument instanceof SensitiveParameterValue) {
                    return;
                }
                if (is_array($argument)) {
                    foreach ($argument as $part) {
                        $walk($part);
                    }
                } elseif (is_string($argument)) {
                    expect($argument)->not->toContain($needle);
                }
            };
            foreach ($frame['args'] ?? [] as $argument) {
                $walk($argument);
            }
        }
    };
    try {
        foreach ([static fn () => $class::parse(" \t".$needle."\r\n"), static fn () => new $class($needle)] as $call) {
            try {
                $call();
                test()->fail('Invalid personal tax input must reach its safe typed failure.');
            } catch (InvalidNumberException $error) {
                expect($error::class)->toBe($exception)->and($error->reason)->toBe(GenericInvalidReason::InvalidFormat);
                $assertSafe($error);
            }
        }
        foreach ([
            static fn () => $class::parse([$needle]),
            static fn () => $class::tryParse([$needle]),
            static fn () => $class::check([$needle]),
            static fn () => $class::isValid([$needle]),
            static fn () => new $class([$needle]),
            static fn () => $class::parse($valid)->format([$needle]),
            static fn () => $exception::invalidFormat([$needle]),
            static fn () => $exception::invalidLength([$needle]),
            static fn () => $exception::invalidComponent([$needle]),
        ] as $call) {
            try {
                $call();
                test()->fail('Wrongly typed personal tax input must fail before coercion.');
            } catch (TypeError $error) {
                $assertSafe($error);
            }
        }
        foreach (['invalidFormat', 'invalidLength', 'invalidComponent'] as $method) {
            $first = $exception::$method($needle);
            $other = $exception::$method('a-different-input');
            expect($first->getMessage())->toBe($other->getMessage())->and($first->value)->toBe($needle);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
})->with('CRA format-only personal tax types');

it('does not implicitly convert ITN TTN or SIN objects across native types', function (): void {
    expect(class_exists(Itn::class))->toBeTrue()->and(class_exists(Ttn::class))->toBeTrue();
    // These constructed lexical strings also clear the existing SIN arithmetic.
    // A shared string does not make two typed objects interchangeable.
    $itn = Itn::parse('080000003');
    $ttn = Ttn::parse('010000008');
    expect(Sin::isValid($itn->value()))->toBeTrue()->and(Sin::isValid($ttn->value()))->toBeTrue();
    expect(static fn () => Ttn::parse($itn))->toThrow(TypeError::class)
        ->and(static fn () => Itn::parse($ttn))->toThrow(TypeError::class)
        ->and(static fn () => Sin::parse($itn))->toThrow(TypeError::class)
        ->and(static fn () => Sin::parse($ttn))->toThrow(TypeError::class)
        ->and(Itn::check($ttn->value()))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Ttn::check($itn->value()))->toBe(GenericInvalidReason::InvalidComponent);
});
