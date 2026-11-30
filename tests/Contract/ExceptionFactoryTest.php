<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\InvalidNumberException;

/*
 * Shared public exception factory names accept the same arguments on each type.
 */

/** @return array<class-string<InvalidNumberException>, ReflectionClass<InvalidNumberException>> */
function exceptionFactoryClasses(): array
{
    $root = dirname(__DIR__, 2).'/src';
    $out = [];
    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (! str_ends_with($file->getFilename(), 'Exception.php')) {
            continue;
        }
        $class = 'Stdnum\\'.str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($root) + 1));
        if (class_exists($class) && is_subclass_of($class, InvalidNumberException::class)) {
            $out[$class] = new ReflectionClass($class);
        }
    }
    ksort($out);

    return $out;
}

it('gives a factory name shared by several exceptions the same required arguments everywhere', function (): void {
    $classes = exceptionFactoryClasses();
    // Every concrete per-type exception; a new one joins the check automatically.
    expect($classes)->toHaveCount(count(\Stdnum\Registry\Registry::all()));

    $required = [];
    foreach ($classes as $class => $reflection) {
        foreach ($reflection->getMethods(ReflectionMethod::IS_STATIC | ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== $class) {
                continue;
            }
            $required[$method->getName()][$class] = $method->getNumberOfRequiredParameters();
        }
    }

    $shared = array_filter($required, static fn (array $byClass): bool => count($byClass) > 1);
    expect(array_keys($shared))->toContain('invalidDate', 'invalidComponent', 'invalidLength', 'invalidFormat', 'invalidChecksum');

    $inconsistent = [];
    foreach ($shared as $name => $byClass) {
        if (count(array_unique($byClass)) > 1) {
            $inconsistent[$name] = $byClass;
        }
    }
    expect($inconsistent)->toBe([]);
});

it('ends a factory message with its detail when one is given, and with a full stop when not', function (string $class, string $factory): void {
    // `$detail` is optional on these five so that a shared factory name takes the same
    // required arguments everywhere; the message still has to read right both ways.
    $plain = $class::$factory('0000000000');
    $detailed = $class::$factory('0000000000', 'month 13');

    expect($plain->getMessage())->toEndWith('.')
        ->and($plain->getMessage())->not->toContain(': ')
        ->and($detailed->getMessage())->toEndWith(': month 13')
        ->and(substr_count($detailed->getMessage(), 'month 13'))->toBe(1)
        ->and($detailed->reason)->toBe($plain->reason);
})->with([
    ['Stdnum\\BG\\InvalidVatException', 'invalidDate'],
    ['Stdnum\\CZ\\InvalidRcException', 'invalidComponent'],
    ['Stdnum\\CZ\\InvalidVatException', 'invalidDate'],
    ['Stdnum\\CZ\\InvalidVatException', 'invalidComponent'],
    ['Stdnum\\LV\\InvalidVatException', 'invalidDate'],
]);
