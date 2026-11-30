<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SensitiveIdentifier;
use Stdnum\CZ\BankAccount;
use Stdnum\ES\Ccc;
use Stdnum\Global\Grid;
use Stdnum\InvalidNumberException;
use Stdnum\IT\Aic;
use Stdnum\RS\Pib;
use Stdnum\US\Uei;

dataset('arithmetic construction', [
    'cz.bank_account' => ['cz.bank_account', BankAccount::class],
    'es.ccc' => ['es.ccc', Ccc::class],
    'global.grid' => ['global.grid', Grid::class],
    'it.aic' => ['it.aic', Aic::class],
    'rs.pib' => ['rs.pib', Pib::class],
    'us.uei' => ['us.uei', Uei::class],
]);

function arithmeticFake(string $class, array $arguments): object
{
    // Every seed in these unparameterized domains must return an instance.
    try {
        $number = $class::fake(...$arguments);
    } catch (InvalidNumberException|InvalidArgumentException $refusal) {
        test()->fail($class.' refused a valid construction: '.$refusal::class);
    }
    expect($number instanceof $class)->toBeTrue();

    return $number;
}

it('constructs the independent authority-derived arithmetic stream', function (string $id, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $expectations = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $seeds = [...range(0, 1999), -1, -42, 2147483647, 4294967295, 4294967296, 4294967338, PHP_INT_MIN, PHP_INT_MAX];
    $step = 0x6D2B79F5;
    for ($position = 0; $position < 3; $position++) {
        $seeds[] = -$step - $position * $step;
        $seeds[] = 394144346 - $position * $step;
    }
    expect(count($seeds))->toBe($expectations['seed_count']);
    $stream = hash_init('sha256');
    foreach ($seeds as $seed) {
        $number = arithmeticFake($class, ['seed' => $seed]);
        $value = $number->compact();
        expect($class::isValid($value))->toBeTrue();
        hash_update($stream, $value."\n");
    }
    expect(hash_final($stream))->toBe($expectations['sha256'][$id]);
})->with('arithmetic construction');

it('uses one global seed for omitted or null and ignores clocks for arithmetic construction', function (string $id, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    $clock = new class () extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Dateless Faker inspected a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Dateless Faker inspected a clock.');
        }
    };
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(65439);
        $expected = [mt_rand(), mt_rand()];
        mt_srand(65439);
        $number = arithmeticFake($class, [$seed, $clock]);
        $replay = arithmeticFake($class, ['seed' => $seed & 0xFFFFFFFF]);
        expect($number->compact() === $replay->compact())->toBeTrue()
            ->and([mt_rand(), mt_rand()])->toBe($expected);
        if ($number instanceof SensitiveIdentifier) {
            expect((string) $number === $number->compact())->toBeTrue()
                ->and($number->jsonSerialize() === (string) $number)->toBeTrue()
                ->and($number->__debugInfo())->toBe([])
                ->and(unserialize(serialize($number))->compact())->toBe($number->compact());
        }
    }
    foreach ([[], ['seed' => null], ['now' => $clock], [null, $clock]] as $arguments) {
        mt_srand(31713);
        $selected = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand()];
        mt_srand(31713);
        $raw = arithmeticFake($class, $arguments)->compact();
        expect([mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw === arithmeticFake($class, ['seed' => $selected])->compact())->toBeTrue();
    }
})->with('arithmetic construction');
