<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CH\Ahv;
use Stdnum\Contract\Fakeable;
use Stdnum\FakerPHP\IdentifierProvider;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;

function providerOutcome(Closure $call): mixed
{
    try {
        return $call();
    } catch (Throwable $error) {
        return $error;
    }
}

it('exposes the explicitly registered single stdnum formatter', function (): void {
    expect(class_exists(IdentifierProvider::class))->toBeTrue();
    $method = new ReflectionMethod(IdentifierProvider::class, 'stdnumIdentifier');
    expect(get_class_methods(IdentifierProvider::class))->toBe(['stdnumIdentifier'])
        ->and((string) $method->getReturnType())->toBe(Fakeable::class);
});

it('dispatches once by name and returns the original native object', function (): void {
    $native = new class () implements Fakeable {
        public static array $calls;

        public static self $result;

        public static function fake(?string $option = null, ?DateTimeImmutable $now = null, ?int $seed = null): static
        {
            self::$calls[] = [$option, $now, $seed];

            return self::$result;
        }
    };
    $native::$result = $native;
    $native::$calls = [];
    $entry = Registry::resolve('ro.cnp');
    $entry['class'] = $native::class;
    Registry::flush();
    (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, [$entry]);
    $now = new DateTimeImmutable('2001-03-04T12:34:56+05:45');
    $result = providerOutcome(fn () => (new IdentifierProvider())->stdnumIdentifier('ro.cnp', seed: -17, now: $now));
    expect($result)->toBe($native)->and($native::$calls)->toBe([[null, $now, -17]]);
});

it('refuses invalid selectors without conversion, random draws or identifier-bearing diagnostics', function (): void {
    $provider = new IdentifierProvider();
    $stringable = new class () implements Stringable {
        public int $calls = 0;

        public function __toString(): string
        {
            $this->calls++;

            return 'ro.cnp';
        }
    };
    $throwing = new class () implements Stringable {
        public function __toString(): string
        {
            throw new LogicException('Selector conversion was invoked.');
        }
    };
    $resource = fopen('php://memory', 'r+');
    expect($resource)->toBeResource();
    $malformed = 'unknown.synthetic_probe';
    $cases = ['RO.CNP', Cnp::class, '\\'.Cnp::class, 'CH.AHV', Ahv::class, '\\'.Ahv::class, $malformed, '',
        str_repeat('a', 257), "ro.cnp\0", false, 4, 3.5, null, [], new stdClass(), $stringable, $throwing, $resource];
    mt_srand(438);
    $first = mt_rand();
    mt_srand(438);
    foreach ($cases as $input) {
        $error = providerOutcome(fn () => $provider->stdnumIdentifier($input));
        expect($error)->toBeInstanceOf(InvalidArgumentException::class)
            ->and($error->getMessage())->toBe('Unknown identifier selector. Use an exact canonical ID string such as "ro.cnp".')
            ->and($error->getPrevious())->toBeNull();
    }
    fclose($resource);
    expect($stringable->calls)->toBe(0)->and(mt_rand())->toBe($first);
});

it('names a registered type without a generator before any random draw', function (): void {
    $provider = new IdentifierProvider();
    $policy = json_decode(file_get_contents(dirname(__DIR__, 2).'/resources/registry/faker-quality.json'), true, flags: JSON_THROW_ON_ERROR);
    $withoutGenerator = array_column(array_filter($policy['rows'], static fn (array $row): bool => $row['missing_generation_reason'] !== null), 'id');
    expect($withoutGenerator)->toHaveCount(12);
    mt_srand(438);
    $first = mt_rand();
    mt_srand(438);
    foreach ($withoutGenerator as $id) {
        $error = providerOutcome(fn () => $provider->stdnumIdentifier($id));
        expect($error)->toBeInstanceOf(InvalidArgumentException::class)
            ->and($error->getMessage())->toBe("The identifier type \"{$id}\" has no generator.")
            ->and($error->getPrevious())->toBeNull();
    }
    expect(mt_rand())->toBe($first);
});

it('forwards the clock and propagates native generation refusals before seeding', function (): void {
    $provider = new IdentifierProvider();
    $now = new DateTimeImmutable('1799-12-31 UTC');
    $expected = providerOutcome(fn () => Cnp::fake(now: $now));
    expect($expected)->toBeInstanceOf(InvalidArgumentException::class);
    mt_srand(1955);
    $first = mt_rand();
    mt_srand(1955);
    $result = providerOutcome(fn () => $provider->stdnumIdentifier('ro.cnp', now: $now));
    expect($result)->toBeInstanceOf($expected::class)
        ->and($result->getMessage())->toBe($expected->getMessage())
        ->and(mt_rand())->toBe($first);
});
