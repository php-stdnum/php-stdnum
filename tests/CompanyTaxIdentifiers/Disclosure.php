<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CompanyTaxIdentifiers;

use LogicException;
use ReflectionClass;
use ReflectionProperty;
use SensitiveParameter;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;

/** Shared observations for fully masked entity and tax identifiers. */
final class Disclosure
{
    public static function verify(string $class, string $canonical, string $spelling, string $invalid, InvalidReason $reason): void
    {
        $reflect = new ReflectionClass($class);
        expect($reflect->isFinal())->toBeTrue()->and($reflect->isReadOnly())->toBeTrue()
            ->and($reflect->implementsInterface(SensitiveIdentifier::class))->toBeTrue()
            ->and($reflect->getProperties(ReflectionProperty::IS_PUBLIC))->toBeEmpty();
        $format = $class.'Format';
        $mask = str_repeat('*', strlen($canonical));
        expect($class::check($spelling))->toBeNull()->and($class::isValid($spelling))->toBeTrue();
        foreach ([new $class($spelling), $class::parse($spelling), $class::tryParse($spelling)] as $number) {
            expect($number->value())->toBe($canonical)->and($number->compact())->toBe($canonical)
                ->and($number->format($format::Raw))->toBe($canonical)
                ->and($number->format($format::Masked))->toBe($mask)->and($number->format())->toBe($number->compact())
                ->and((string) $number)->toBe($number->compact())->and($number->jsonSerialize())->toBe($number->compact())
                ->and(json_decode(json_encode($number, JSON_THROW_ON_ERROR), true))->toBe($canonical)
                ->and($number->__debugInfo())->toBe([]);
            ob_start();
            var_dump($number);
            expect(ob_get_clean())->not->toContain($canonical);
            expect(unserialize(serialize($number))->compact())->toBe($number->compact());
            expect(static fn () => $reflect->newInstanceWithoutConstructor()->__unserialize(['number' => $canonical]))
                ->toThrow(LogicException::class);
        }
        foreach ([[$invalid, $reason], [str_repeat('7', 129), InputRejection::TooLarge]] as [$bad, $why]) {
            expect($class::tryParse($bad))->toBeNull()->and($class::isValid($bad))->toBeFalse()
                ->and($class::check($bad))->toBe($why);
            $exception = $reflect->getNamespaceName().'\\Invalid'.$reflect->getShortName().'Exception';
            try {
                $class::parse($bad);
                test()->fail('Invalid input must throw.');
            } catch (InvalidNumberException $failure) {
                expect($failure::class)->toBe($exception)->and($failure->reason)->toBe($why)
                    ->and($failure->value)->toBe('[redacted]')
                    ->and($failure->getMessage())->not->toBe('')->not->toContain($bad)
                    ->and(json_encode($failure, JSON_THROW_ON_ERROR))->not->toContain($bad)
                    ->and($failure->getTraceAsString())->not->toContain($bad);
            }
        }
        foreach ($reflect->getMethods() as $method) {
            foreach ($method->getParameters() as $parameter) {
                expect($parameter->getAttributes(SensitiveParameter::class))->not->toBeEmpty();
            }
        }
    }
}
