<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EU\Eori;
use Stdnum\Global\Doi;
use Stdnum\Global\Iban;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\PresentationException;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\Tests\Contract\InvalidInputs;

it('masks canonical positions on every registered type without changing the object', function (string $id): void {
    $class = Registry::resolve($id)['class'];
    $options = (new ReflectionMethod($class, 'parse'))->getParameters();
    $now = new DateTimeImmutable(InvalidInputs::NOW, new DateTimeZone('UTC'));
    $args = in_array('now', array_column($options, 'name'), true) ? ['now' => $now] : [];
    $object = $class::parse(InvalidInputs::SAMPLES[$class], ...$args);
    $original = $object->compact();
    $stored = serialize($object);
    $presenter = new IdentifierPresenter();
    $default = $presenter->present($object, 'masked');
    expect($object->mask())->toBe($default)
        ->and($object->mask(pattern: null))->toBe($default)
        ->and($presenter->mask($object))->toBe($default);

    // Independent reference: select positions in the original text with mbstring (test only).
    $size = mb_strlen($original, 'UTF-8');
    $hidden = str_repeat('*', $size);
    $patterns = [$hidden];
    if ($size > 1) {
        $patterns[] = '#'.substr($hidden, 1);
        $patterns[] = substr($hidden, 1).'#';
        $patterns[] = substr_replace($hidden, '#', intdiv($size, 2), 1);
        $patterns[] = substr(str_repeat('*#', $size), 0, $size);
    }
    foreach ($patterns as $pattern) {
        $expected = '';
        for ($i = 0; $i < $size; $i++) {
            $expected .= $pattern[$i] === '#' ? mb_substr($original, $i, 1, 'UTF-8') : '*';
        }
        if ($expected === $original) {
            expect(fn () => $object->mask($pattern))->toThrow(InvalidArgumentException::class);
        } else {
            expect($object->mask(pattern: $pattern))->toBe($expected)
                ->and($presenter->mask($object, pattern: $pattern))->toBe($expected);
        }
    }

    foreach (['', $hidden.'*', substr($hidden, 1), str_repeat('#', $size), '!'.substr($hidden, 1)] as $invalid) {
        expect(fn () => $object->mask($invalid))->toThrow(InvalidArgumentException::class);
    }
    expect($object->mask())->toBe($default)
        ->and($object->compact())->toBe($original)
        ->and(serialize($object))->toBe($stored)
        ->and(unserialize($stored)->compact())->toBe($original)
        ->and(json_decode(json_encode($object, JSON_THROW_ON_ERROR)))->toBe($original);
})->with(static fn (): array => array_column(Registry::all(), 'id', 'id'));

it('counts Unicode code points and keeps selected characters intact', function (): void {
    $doi = Doi::parse('8/Ă🦆*');
    expect($doi->mask())->toBe('*********')
        ->and($doi->mask('**##*'))->toBe('**Ă🦆*')
        ->and($doi->mask('*****'))->toBe('*****')
        ->and(Doi::parse("8/e\u{301}")->mask('**##'))->toBe("**e\u{301}")
        ->and(fn () => $doi->mask('*********'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $doi->mask('####*'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Eori::parse('SE***')->mask('##***'))->toThrow(InvalidArgumentException::class)
        ->and(Eori::parse('SE***')->mask('*****'))->toBe('*****');
});

it('applies the pattern to a compact account and leaves the BBAN intact', function (): void {
    $iban = Iban::fromBban('RO', 'TEST0000000000001234');
    expect($iban->mask())->toBe('RO******************1234')
        ->and($iban->mask('##********************##'))->toBe('RO********************34')
        ->and($iban->bban())->toBe('TEST0000000000001234')
        ->and(Iban::parse('RO85 TEST 0000 0000 0000 1234')->mask('##********************##'))->toBe('RO********************34');
});

it('keeps pattern errors independent of the value and the supplied text', function (): void {
    $cnp = Cnp::parse('2700925426704');
    $presenter = new IdentifierPresenter();
    $before = print_r($cnp, true);
    expect($cnp->mask('**********###'))->toBe('**********704')
        ->and($cnp->mask('***********##'))->toBe('***********04')
        ->and(print_r($cnp, true))->toBe($before)
        ->and(fn () => $presenter->mask(new stdClass(), '*'))->toThrow(PresentationException::class)
        ->and(fn () => $cnp->mask([]))->toThrow(TypeError::class);

    foreach (['***###', 'private-input', "************\0", "************\n", "************\xff", '************é'] as $invalid) {
        try {
            $presenter->mask($cnp, $invalid);
            test()->fail('An invalid pattern was accepted.');
        } catch (InvalidArgumentException $exception) {
            expect($exception->getMessage())->toBe('Invalid identifier mask pattern.')
                ->and($exception->getPrevious())->toBeNull();
            foreach ($exception->getTrace() as $frame) {
                if (str_starts_with($frame['class'] ?? '', 'Stdnum\\')) {
                    foreach ($frame['args'] ?? [] as $argument) {
                        expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
        }
    }
});
