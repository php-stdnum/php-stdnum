<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\BusinessNumber;
use Stdnum\CA\GstHst;
use Stdnum\CA\Itn;
use Stdnum\CA\TrustAccountNumber;
use Stdnum\CA\Ttn;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Validator;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;

/** These are library construction policies, not issuer allocation ranges. */
function caLexicalTypes(): array
{
    return [
        'BN' => ['ca.business_number', BusinessNumber::class, '/\A[0-9]{9}\z/D', '601103752'],
        'GST HST' => ['ca.gst_hst', GstHst::class, '/\A[0-9]{9}RT0001\z/D', '601103752RT0001'],
        'ITN' => ['ca.itn', Itn::class, '/\A0[89][0-9]{7}\z/D', '094482905'],
        'trust account' => ['ca.trust_account_number', TrustAccountNumber::class, '/\AT[0-9]{8}\z/D', 'T60110375'],
        'TTN' => ['ca.ttn', Ttn::class, '/\A0[13][0-9]{7}\z/D', '034482905'],
    ];
}

/** Missing methods and malformed generated values are assertion RED, never bootstrap errors. */
function caLexicalGenerated(string $class, #[SensitiveParameter] array $arguments = []): Validator
{
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    expect(method_exists($class, 'fake'))->toBeTrue();
    try {
        return $class::fake(...$arguments);
    } catch (Throwable $error) {
        test()->fail('Lexical construction must succeed: '.$error::class);
    }
}

function caLexicalFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)
        ->and($data['ids'])->toBe(array_column(caLexicalTypes(), 0))
        ->and($data['rows'])->toHaveCount(2008);

    return $data;
}

it('declares a minimal typed lexical Faker with sensitive seed and ignored clock', function (string $id, string $class): void {
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue();
    expect(method_exists($class, 'fake'))->toBeTrue();
    $method = new ReflectionMethod($class, 'fake');
    expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()
        ->and((string) $method->getReturnType())->toBe('static');
    $parameters = $method->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['seed', 'now']);
    foreach ($parameters as $index => $parameter) {
        expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
            ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
            ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    expect($class::corroboration())->toBe([]);
})->with(caLexicalTypes());

it('matches independent integer arithmetic for every lexical seed zero through 1999', function (string $id, string $class, string $grammar): void {
    $fixture = caLexicalFixture();
    $column = array_search($id, $fixture['ids'], true) + 1;
    $now = new DateTimeImmutable('2026-11-09T12:34:56+03:00');
    $prefixes = [];
    foreach (array_slice($fixture['rows'], 0, 2000) as $seed => $row) {
        expect($row[0])->toBe($seed);
        $value = caLexicalGenerated($class, ['seed' => $seed, 'now' => $now]);
        $raw = $value->compact();
        expect($raw)->toBe($row[$column])->and(preg_match($grammar, $raw))->toBe(1)
            ->and($value::class)->toBe($class)
            ->and($class::parse($raw)->compact())->toBe($raw)->and($class::check($raw))->toBeNull()
            ->and(caLexicalGenerated($class, ['seed' => $seed, 'now' => $now])->compact())->toBe($raw);
        if (in_array($id, ['ca.business_number', 'ca.gst_hst'], true)) {
            expect(substr($raw, 0, 9))->not->toBe('000000000');
        } elseif ($id === 'ca.trust_account_number') {
            expect($raw)->not->toBe('T00000000');
        } else {
            $prefixes[substr($raw, 0, 2)] = true;
        }
    }
    if ($id === 'ca.itn' || $id === 'ca.ttn') {
        ksort($prefixes);
        expect(array_keys($prefixes))->toBe($id === 'ca.itn' ? ['08', '09'] : ['01', '03']);
    }
})->with(caLexicalTypes());

it('pins fixed lexical seed outputs and identical named positional normalized extreme seed calls', function (string $id, string $class, string $grammar, string $anchor): void {
    expect(caLexicalGenerated($class, ['seed' => 42])->compact())->toBe($anchor);
    $fixture = caLexicalFixture();
    $column = array_search($id, $fixture['ids'], true) + 1;
    $rows = array_merge(array_slice($fixture['rows'], 0, 2), [$fixture['rows'][42]], array_slice($fixture['rows'], 2000));
    foreach ($rows as $row) {
        $seed = $row[0];
        $expected = $row[$column];
        $now = new DateTimeImmutable('1850-01-01T00:00:00Z');
        expect(caLexicalGenerated($class, ['seed' => $seed, 'now' => $now])->compact())->toBe($expected)
            ->and(caLexicalGenerated($class, [$seed, $now])->compact())->toBe($expected)
            ->and(caLexicalGenerated($class, ['seed' => $seed & 0xFFFFFFFF])->compact())->toBe($expected)
            ->and(preg_match($grammar, $expected))->toBe(1);
    }
})->with(caLexicalTypes());

it('ignores omitted null ordinary and extreme clocks without inspecting the supplied lexical clock', function (string $id, string $class, string $grammar, string $anchor): void {
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect(caLexicalGenerated($class, ['seed' => 42, 'now' => $now])->compact())->toBe($anchor);
    }
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('A lexical Faker must never format the supplied clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('A lexical Faker must never read the supplied timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('A lexical Faker must never normalize the supplied clock.');
        }
    };
    expect(caLexicalGenerated($class, ['seed' => 42, 'now' => $clock])->compact())->toBe($anchor)
        ->and(caLexicalGenerated($class, ['seed' => 42])->compact())->toBe($anchor);
})->with(caLexicalTypes());

it('preserves exact lexical global MT state for explicit null omitted named and positional seeds', function (string $id, string $class): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(618490);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(618490);
        caLexicalGenerated($class, ['seed' => $seed]);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1900-01-01')]] as $arguments) {
        mt_srand(618490);
        $selectedSeed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(618490);
        $value = caLexicalGenerated($class, $arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($value)->toBe(caLexicalGenerated($class, ['seed' => $selectedSeed])->compact());
    }
})->with(caLexicalTypes());

it('preserves lexical parser endpoints placeholders prefixes and zeroes without invented checksum', function (string $id, string $class): void {
    caLexicalGenerated($class, ['seed' => 42]);
    $endpoints = [
        'ca.business_number' => ['000000000', '000000001', '999999999'],
        'ca.gst_hst' => ['000000000RT0000', '000000001RT0001', '999999999RT0001', '000000000RT9999'],
        'ca.itn' => ['080000000', '089999999', '090000000', '099999999'],
        'ca.trust_account_number' => ['T00000000', 'T00000001', 'T99999999'],
        'ca.ttn' => ['010000000', '019999999', '030000000', '039999999'],
    ];
    foreach ($endpoints[$id] as $value) {
        expect($class::check($value))->toBeNull()->and($class::parse($value)->compact())->toBe($value);
    }
    expect($class::corroboration())->toBe([]);
    $fixture = caLexicalFixture();
    $column = array_search($id, $fixture['ids'], true) + 1;
    $lowest = min(array_column(array_slice($fixture['rows'], 0, 2000), $column));
    $highest = max(array_column(array_slice($fixture['rows'], 0, 2000), $column));
    foreach ([$lowest, $highest] as $endpoint) {
        $matching = array_values(array_filter($fixture['rows'], static fn (array $row): bool => $row[$column] === $endpoint));
        expect($matching)->not->toBe([]);
        expect(caLexicalGenerated($class, ['seed' => $matching[0][0]])->compact())->toBe($endpoint);
    }
})->with(caLexicalTypes());

it('keeps generated lexical objects selected and masked through the generic boundary', function (string $id, string $class): void {
    $generated = caLexicalGenerated($class, ['seed' => 42]);
    $codec = new IdentifierCodec($id);
    $presenter = new IdentifierPresenter();
    expect($codec->parse($generated)->compact())->toBe($generated->compact())
        ->and($presenter->present($generated, 'canonical'))->toBe($generated->compact());
    $masked = $presenter->present($generated, 'masked');
    expect($masked)->toContain('*')->not->toBe($generated->compact());
    foreach (caLexicalTypes() as [$otherId, $otherClass]) {
        if ($otherId === $id) {
            continue;
        }
        $other = caLexicalGenerated($otherClass, ['seed' => 42]);
        try {
            $codec->parse($other);
            test()->fail('A lexical generated object must retain its exact registered type.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')
                ->and($error->getMessage())->not->toContain($other->compact());
        }
    }
})->with(caLexicalTypes());

it('protects actual lexical Faker typed failures and refuses unused generation options before RNG', function (string $id, string $class): void {
    caLexicalGenerated($class, ['seed' => 42]);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $needle = 'private-lexical-selector-19480572';
    try {
        foreach ([['seed' => [$needle]], ['now' => [$needle]], ['seed' => $needle], ['now' => $needle], ['seed' => new BusinessNumber('012345678')]] as $arguments) {
            mt_srand(618490);
            $expected = mt_rand();
            mt_srand(618490);
            try {
                $class::fake(...$arguments);
                test()->fail('Wrong lexical Faker argument types must be refused.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)
                    ->and($error->getMessage())->not->toContain($needle);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class && ($frame['function'] ?? '') === 'fake'));
                expect($frames)->toHaveCount(1);
                foreach ($frames[0]['args'] as $argument) {
                    expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        foreach (['birthDate', 'sex', 'reserved', 'status'] as $option) {
            mt_srand(618490);
            $expected = mt_rand();
            mt_srand(618490);
            try {
                $class::fake(...[$option => $needle]);
                test()->fail('The lexical Faker must expose no invented generation option.');
            } catch (Error $error) {
                expect($error->getMessage())->toBe('Unknown named parameter $'.$option)
                    ->and(mt_rand())->toBe($expected);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
})->with(caLexicalTypes());

it('retains explicit lexical quality without checksum formation or issuance promises', function (string $id, string $class): void {
    caLexicalGenerated($class, ['seed' => 42]);
    $path = dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json';
    expect(is_file($path))->toBeTrue();
    $manifest = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    expect($manifest['schema_version'])->toBe(1);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === $id));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe($class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['LEXICAL_ONLY'])
        ->and($row['formation_rules'])->toBe([])->and($row['control_rules'])->toBe([])
        ->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['rng']['algorithm'])->toBe('mulberry32')
        ->and($row['rng']['seed_normalization'])->toBe('uint32')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)
        ->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and($row['assignment'])->toBe([
            'issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false,
            'fictional' => false, 'holder_association' => false, 'current_status' => false,
        ]);
})->with(caLexicalTypes());
