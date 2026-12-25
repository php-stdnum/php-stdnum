<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\InvalidNumberException;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;

it('preserves canonical text across value and presentation boundaries', function (string $class, array $sample): void {
    $clock = IdentifierSamples::now();
    $codec = new IdentifierCodec($class, now: $clock);
    $parsed = $codec->parse($sample['normalized']);
    expect($parsed->compact())->toBe($sample['canonical']);
    $objects = [$parsed];
    if (is_subclass_of($class, Fakeable::class)) {
        $objects[] = $class::fake(seed: 42, now: $clock);
    }
    $presenter = new IdentifierPresenter();
    foreach ($objects as $value) {
        $text = $value->compact();
        expect((string) $value)->toBe($text)
            ->and($value->jsonSerialize())->toBe($text)
            ->and($presenter->present($value))->toBe($text)
            ->and($presenter->present($value, 'masked'))->not->toBe($text);
        $copy = unserialize(serialize($value));
        expect($copy::class)->toBe($class)->and($copy->compact())->toBe($text)
            ->and($copy)->toEqual($value);
    }
})->with(function (): iterable {
    foreach (IdentifierSamples::all() as $class => $sample) {
        yield $class => [$class, $sample];
    }
});

it('validates restored text and hides rejected native payloads from diagnostics', function (): void {
    $marker = 'bad-passport-input';
    foreach ([[], ['value' => 17], ['value' => [$marker]], ['number' => $marker], ['value' => $marker]] as $payload) {
        $target = (new ReflectionClass(\Stdnum\US\Passport::class))->newInstanceWithoutConstructor();
        try {
            $target->__unserialize($payload);
            test()->fail('An invalid serialized value must be rejected.');
        } catch (InvalidArgumentException|\Stdnum\US\InvalidPassportException $error) {
            expect($error->getMessage())->not->toContain($marker)->and($error->getPrevious())->toBeNull();
        }
    }
});

it('preserves the supplied civil day and revalidates the dated payload', function (): void {
    $day = new DateTimeImmutable('2100-03-01T00:01:00+14:00');
    $number = \Stdnum\TW\TaxCode::parse('21000301QX', now: $day);
    expect(unserialize(serialize($number)))->toEqual($number)
        ->and($number->__serialize())->toBe(['value' => '21000301QX', 'day' => '+2100-03-01']);
    foreach ([
        [], ['value' => false, 'day' => null], ['value' => '21000301QX'],
        ['value' => '21000301QX', 'day' => 2100], ['value' => '21000301QX', 'day' => "+2100-03-01\0"],
        ['value' => '21000301QX', 'day' => '+2100-02-31'], ['value' => '21000301QX', 'day' => '+2100-02-28'],
        ['value' => 'bad-dated-input', 'day' => null],
    ] as $payload) {
        $target = (new ReflectionClass(\Stdnum\TW\TaxCode::class))->newInstanceWithoutConstructor();
        try {
            $target->__unserialize($payload);
            test()->fail('A malformed reference day or invalid identifier must be rejected.');
        } catch (InvalidArgumentException|\Stdnum\TW\InvalidTaxCodeException $error) {
            foreach (['21000301QX', 'bad-dated-input'] as $input) {
                expect(\Stdnum\Tests\Contract\InvalidInputs::leak($error->getMessage(), $input))->toBeNull();
            }
            expect($error->getPrevious())->toBeNull();
        }
    }
});

it('restores corroboration for checked and unchecked lexical branches', function (): void {
    foreach ([
        [\Stdnum\PY\Ruc::class, '44444401', '44444401-7'],
        [\Stdnum\Global\Meid::class, 'AF0123450ABCDE', 'AF0123450ABCDEC'],
    ] as [$class, $bare, $checked]) {
        foreach ([$bare => [], $checked => [\Stdnum\Contract\Corroboration::Checksum]] as $input => $evidence) {
            $copy = unserialize(serialize($class::parse((string) $input)));
            expect($copy->compact())->toBe($bare)->and($copy->corroborations())->toBe($evidence);
        }
    }
});

it('restores every registered identifier only by validating its text again', function (string $class, array $sample): void {
    $clock = IdentifierSamples::now();
    $object = (new IdentifierCodec($class, now: $clock))->parse($sample['valid']);
    // The last payload holds a valid sample under an unknown key, so the restore path refuses it in its own words.
    $payloads = [[], ['value' => 17], ['value' => ''], ['value' => $sample['invalid']], ['number' => $sample['valid']]];
    if (in_array($class, [\Stdnum\RO\Cnp\Cnp::class, \Stdnum\IT\CodiceFiscale\CodiceFiscale::class], true)) {
        $payloads = [...$payloads, ['value' => $sample['valid']], ['value' => $sample['valid'], 'reference' => '2026-06-15'], ['value' => $sample['invalid'], 'reference' => $clock]];
    }
    foreach ($payloads as $payload) {
        $target = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        try {
            $target->__unserialize($payload);
            test()->fail('An altered serialized identifier was restored.');
        } catch (InvalidArgumentException|InvalidNumberException $error) {
            expect($error->getPrevious())->toBeNull()
                ->and(\Stdnum\Tests\Contract\InvalidInputs::leak($error->getMessage(), $sample['valid']))->toBeNull()
                ->and(\Stdnum\Tests\Contract\InvalidInputs::leak($error->getMessage(), $sample['invalid']))->toBeNull();
        }
    }
    // Earlier payloads of the identifiers without a sensitive marker held PHP's default object properties,
    // without a recorded reference day: they restore as an object created without an explicit reference.
    if (! is_subclass_of($class, SensitiveIdentifier::class)) {
        $legacy = static fn (array $properties): string => 'O:'.strlen($class).':"'.$class.'":'.substr(serialize($properties), 2);
        $plain = (new IdentifierCodec($class))->parse($sample['valid']);
        $earlier = array_filter((array) $plain, static fn (string $key): bool => $key !== "\0".$class."\0validationDay", ARRAY_FILTER_USE_KEY);
        expect(unserialize($legacy($earlier)))->toEqual($plain);
        expect(fn () => unserialize($legacy(['value' => $sample['invalid']] + $earlier)))->toThrow(InvalidNumberException::class)
            ->and(fn () => unserialize($legacy([])))->toThrow(InvalidArgumentException::class);
    }
})->with(function (): iterable {
    foreach (IdentifierSamples::all() as $class => $sample) {
        yield $class => [$class, $sample];
    }
});

it('refuses a serialized identifier relabelled as another registered class', function (): void {
    foreach ([
        [\Stdnum\RO\Vat::class, \Stdnum\HU\Vat::class],
        [\Stdnum\Global\Iban::class, \Stdnum\Global\Bic::class],
        [\Stdnum\RO\Cnp\Cnp::class, \Stdnum\PL\Pesel\Pesel::class],
    ] as [$from, $to]) {
        $payload = serialize($from::parse(IdentifierSamples::all()[$from]['valid'], ...($from === \Stdnum\RO\Cnp\Cnp::class ? ['now' => IdentifierSamples::now()] : [])));
        $swapped = str_replace('O:'.strlen($from).':"'.$from.'"', 'O:'.strlen($to).':"'.$to.'"', $payload);
        expect($swapped)->not->toBe($payload)
            ->and(fn () => unserialize($swapped))->toThrow(InvalidNumberException::class);
    }
});

it('restores dated identifiers against the reference that validated them', function (): void {
    $reference = new DateTimeImmutable('2090-06-01T08:00:00Z');
    $birth = new DateTimeImmutable('2090-05-01', new DateTimeZone('UTC'));
    foreach ([
        \Stdnum\RO\Cnp\Cnp::fake(seed: 7, birthDate: $birth, now: $reference),
        \Stdnum\IT\CodiceFiscale\CodiceFiscale::fake(birthDate: $birth, seed: 7, now: $reference),
    ] as $object) {
        $class = $object::class;
        $legacy = 'O:'.strlen($class).':"'.$class.'":'.substr(serialize((array) $object), 2);
        expect(array_keys($object->__serialize()))->toBe(['value', 'reference'])
            ->and($object->__serialize()['value'])->toBe($object->compact());
        foreach ([serialize($object), $legacy] as $payload) {
            $copy = unserialize($payload);
            expect($copy)->toEqual($object)->and($copy->birthDate)->toEqual($birth);
        }
    }
    $artificial = \Stdnum\FI\Hetu::parse('010101-900R', allowArtificial: true);
    expect(\Stdnum\FI\Hetu::isValid('010101-900R'))->toBeFalse()
        ->and(unserialize(serialize($artificial)))->toEqual($artificial)
        ->and(unserialize('O:'.strlen(\Stdnum\FI\Hetu::class).':"'.\Stdnum\FI\Hetu::class.'":'.substr(serialize((array) $artificial), 2)))->toEqual($artificial);
});

it('keeps the reference day of every identifier validated against an explicit date', function (string $class): void {
    $reference = new DateTimeImmutable('2090-06-01T08:00:00Z');
    $restored = 0;
    foreach ([1, 2, 3, 4, 5, 6, 7, 8, 42, 4242] as $seed) {
        $object = new $class($class::fake(seed: $seed, now: $reference)->compact(), now: $reference);
        $payload = $object->__serialize();
        expect($payload)->toHaveKey('value')
            ->and(array_key_exists('day', $payload) ? $payload['day'] : $payload['reference']->format('Y-m-d'))->toBe(array_key_exists('day', $payload) ? '+2090-06-01' : '2090-06-01')
            ->and(unserialize(serialize($object)))->toEqual($object);
        $restored++;
    }
    expect($restored)->toBe(10);
})->with(function (): iterable {
    foreach (\Stdnum\Registry\Registry::all() as $entry) {
        $parameters = (new ReflectionMethod($entry['class'], '__construct'))->getParameters();
        if (is_subclass_of($entry['class'], Fakeable::class) && in_array('now', array_map(static fn (ReflectionParameter $p): string => $p->getName(), $parameters), true)) {
            yield $entry['id'] => [$entry['class']];
        }
    }
});

it('requires the reference day in the payload of a sensitive dated identifier', function (string $class): void {
    $value = \Stdnum\Tests\Contract\InvalidInputs::SAMPLES[$class];
    $target = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    expect(fn () => $target->__unserialize(['value' => $value]))
        ->toThrow(InvalidArgumentException::class, 'Serialized identifier requires its value and reference day.');
    $restored = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    $restored->__unserialize(['value' => $value, 'day' => null]);
    expect($restored->compact())->toBe($value);
})->with(function (): iterable {
    $classes = [];
    foreach (\Stdnum\Registry\Registry::all() as $entry) {
        if (in_array(\Stdnum\Support\SerializesDatedIdentifier::class, class_uses($entry['class']), true) && is_subclass_of($entry['class'], SensitiveIdentifier::class)) {
            $classes[$entry['id']] = [$entry['class']];
        }
    }
    expect(array_keys($classes))->toBe(['cn.ric', 'kr.rrn', 'mx.curp', 'tw.tax_code']);

    return $classes;
});
