<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\Registry;
use Stdnum\Tests\Differential\Arm;
use Stdnum\Tests\Differential\Runner;

/** The child deliberately controls its output and exit independently. */
function withControlledDifferential(string $body, Closure $assert): void
{
    $population = count(Registry::all());
    expect($population)->toBeGreaterThan(0);
    $body = str_replace(['__FULL__', '__SHORT__'], [(string) $population, (string) ($population - 1)], $body);
    $probe = tempnam(sys_get_temp_dir(), 'stdnum-controlled-probe-');
    $source = '<?php namespace Stdnum\\Tests\\Differential; final class Probe { public static function verdictSurface(array $corpus, $out): int { '.$body.' } }';
    file_put_contents($probe, $source);
    try {
        $root = dirname(__DIR__, 2);
        $runner = new Runner(new Arm($root, 'base'), new Arm($root, 'head'), ['#'], $probe);
        $assert($runner);
    } finally {
        unlink($probe);
    }
}

dataset('unsafe differential children', [
    'complete output then exit 17' => ['register_shutdown_function(static function (): void { exit(17); }); for ($i=0;$i<__FULL__;$i++) { fwrite($out,"row\\n"); } return __FULL__;'],
    'empty output' => ['return 0;'],
    'complete output without completion marker' => ['for ($i=0;$i<__FULL__;$i++) { fwrite($out,"row\\n"); } exit(0);'],
    'truncated population with claimed full count' => ['for ($i=0;$i<__SHORT__;$i++) { fwrite($out,"row\\n"); } return __FULL__;'],
    'incomplete population with honest count' => ['for ($i=0;$i<__SHORT__;$i++) { fwrite($out,"row\\n"); } return __SHORT__;'],
    'unterminated final observation' => ['for ($i=0;$i<__SHORT__;$i++) { fwrite($out,"row\\n"); } fwrite($out,"row"); return __FULL__;'],
]);

it('refuses failed or incomplete children even when both outputs agree', function (string $body): void {
    withControlledDifferential($body, function (Runner $runner): void {
        expect(fn () => $runner->compare('verdict'))->toThrow(RuntimeException::class);
    });
})->with('unsafe differential children');

it('also refuses failed children during discrimination observations', function (): void {
    withControlledDifferential('register_shutdown_function(static function (): void { exit(17); }); for ($i=0;$i<__FULL__;$i++) { fwrite($out,"row\\n"); } return __FULL__;', function (Runner $runner): void {
        $observe = new ReflectionMethod($runner, 'observe');
        expect(fn () => $observe->invoke($runner, new Arm(dirname(__DIR__, 2), 'control'), 'verdict', ['#']))
            ->toThrow(RuntimeException::class);
    });
});

it('accepts complete successful children and a legitimate zero difference', function (): void {
    withControlledDifferential('for ($i=0;$i<__FULL__;$i++) { fwrite($out,"row\\n"); } return __FULL__;', function (Runner $runner): void {
        expect($runner->compare('verdict'))->toBe([0, count(Registry::all()), []]);
    });
});

it('refuses an empty input population', function (): void {
    $root = dirname(__DIR__, 2);
    $runner = new Runner(new Arm($root, 'base'), new Arm($root, 'head'), [], __DIR__.'/Probe.php');
    expect(fn () => $runner->compare('verdict'))->toThrow(RuntimeException::class, 'population must be nonempty');
});

it('drains large child diagnostics without a pipe deadlock', function (): void {
    withControlledDifferential('fwrite(STDERR, str_repeat("diagnostic", 20000)); return 0;', function (Runner $runner): void {
        expect(fn () => $runner->compare('verdict'))->toThrow(RuntimeException::class, 'failed with exit');
    });
});

it('accepts the real probe with its complete positive population', function (): void {
    $root = dirname(__DIR__, 2);
    $runner = new Runner(new Arm($root, 'base'), new Arm($root, 'head'), ['#'], __DIR__.'/Probe.php');
    foreach (['verdict' => count(Registry::all()), 'format' => count(Registry::all()), 'detection' => 2 * (count(Stdnum\Kind::cases()) + 1)] as $mode => $expected) {
        expect($runner->compare($mode))->toBe([0, $expected, []]);
    }
});

it('independently counts the explicit global detection scope without changing ordinary counts', function (?string $flag): void {
    $previous = getenv('STDNUM_COMPARE_GLOBAL_SCOPE');
    putenv($flag === null ? 'STDNUM_COMPARE_GLOBAL_SCOPE' : 'STDNUM_COMPARE_GLOBAL_SCOPE='.$flag);
    try {
        $root = dirname(__DIR__, 2);
        $runner = new Runner(new Arm($root, 'base'), new Arm($root, 'head'), ['#'], __DIR__.'/Probe.php');
        $populations = ['verdict' => count(Registry::all()), 'format' => count(Registry::all()), 'detection' => $flag === '1' ? 36 : 34];
        foreach ($populations as $mode => $expected) {
            try {
                $observed = $runner->compare($mode);
            } catch (RuntimeException $error) {
                $observed = ['rejected', $error->getMessage()];
            }
            expect($observed)->toBe([0, $expected, []]);
        }
    } finally {
        putenv($previous === false ? 'STDNUM_COMPARE_GLOBAL_SCOPE' : 'STDNUM_COMPARE_GLOBAL_SCOPE='.$previous);
    }
})->with([
    'ordinary unset' => [null],
    'explicit disabled' => ['0'],
    'explicit global' => ['1'],
    'unrecognized flag stays ordinary' => ['yes'],
]);
