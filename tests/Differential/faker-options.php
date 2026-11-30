<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$paths = [];
$observations = [];
$now = new DateTimeImmutable('2026-06-15 12:00:00 UTC');
$emit = static function (string $class, string $case, Closure $call, ?DateTimeImmutable $reference) use (&$observations): void {
    mt_srand(1453);
    $object = null;
    try {
        $object = $call();
    } catch (Throwable $error) {
        $observation = ['exception', $error::class, $error->getMessage()];
    }
    $next = mt_rand();
    if ($object !== null) {
        $clocked = in_array('now', array_map(static fn (ReflectionParameter $p): string => $p->getName(), (new ReflectionMethod($class, 'check'))->getParameters()), true);
        $reason = $clocked ? $class::check($object->value(), now: $reference) : $class::check($object->value());
        $observation = ['value', $object::class, $object->value(), $object->compact(), $object->jsonSerialize(), (string) $object,
            $reason === null ? null : [$reason::class, $reason instanceof UnitEnum ? $reason->name : null, $reason instanceof BackedEnum ? $reason->value : null]];
    }
    $observations[] = json_encode([$class, $case, $observation, $next, $reference?->format('X-m-d\TH:i:s.uP')], JSON_THROW_ON_ERROR);
};
foreach ($classes as $class) {
    $path = realpath((new ReflectionClass($class))->getFileName());
    if ($path === false || ! str_starts_with($path, $armRoot.'/src/')) {
        throw new RuntimeException('A bounded Faker selected the other source tree.');
    }
    $paths[$class] = $path;
    $seeds = [...range(0, 63), PHP_INT_MIN, -4294967296, -1, 2147483648, 4294967295, 4294967296, PHP_INT_MAX];
    foreach ($seeds as $seed) {
        foreach ([$now, new DateTimeImmutable('2024-02-29 00:30:00+14:00')] as $i => $clock) {
            $emit($class, 'seed:'.$seed.':clock:'.$i, static fn () => $class::fake(seed: $seed, now: $clock), $clock);
        }
    }
    $parameters = (new ReflectionMethod($class, 'fake'))->getParameters();
    $positional = [];
    foreach ($parameters as $parameter) {
        $positional[] = match ($parameter->getName()) {
            'seed' => 42,
            'now' => $now,
            default => $parameter->getDefaultValue(),
        };
    }
    $emit($class, 'declared-positional', static fn () => $class::fake(...$positional), $now);
    $emit($class, 'unseeded-controlled', static fn () => $class::fake(now: $now), $now);
    foreach (['DE', 'RO', 'XX', '', 'gr'] as $country) {
        $emit($class, 'country:'.$country, static fn () => $class::fake(country: $country, seed: 42, now: $now), $now);
    }
    $emit($class, 'birth-option', static fn () => $class::fake(birthDate: new DateTimeImmutable('2000-02-29 UTC'), seed: 42, now: $now), $now);
    $emit($class, 'sex-option', static fn () => $class::fake(sex: 'female', seed: 42, now: $now), $now);
    $emit($class, 'strict-seed', static fn () => $class::fake(seed: '42', now: $now), $now);
    $emit($class, 'strict-clock', static fn () => $class::fake(seed: 42, now: new DateTime('2026-06-15 UTC')), $now);
    $emit($class, 'unknown-reserved', static fn () => $class::fake(reserved: true, seed: 42, now: $now), $now);
}
if (count($observations) !== count($classes) * 154) {
    throw new RuntimeException('The bounded Faker rectangle is incomplete.');
}
return $observations;
