<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

function regonFixture(string $name = 'native'): array
{
    $data = json_decode(file_get_contents(__DIR__.'/'.$name.'.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['identity'])->toBe('pl.regon');

    return $data;
}

function regonSuccess(Closure $assertions): void
{
    expect(class_exists(Stdnum\PL\Regon::class))->toBeTrue();
    try {
        $assertions();
    } catch (Throwable $error) {
        if ($error instanceof PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('A source-qualified REGON success must not throw: '.$error::class.': '.$error->getMessage());
    }
}
