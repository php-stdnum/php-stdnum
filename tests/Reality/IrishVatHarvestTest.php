<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Reality\IrishVatHarvest;
use Stdnum\Tests\Reality\RealityCorpus;

/*
 * Each synthetic candidate exercises one independent eligibility check.
 */

/** @return array{carried: array<string, array{source_url: string, retrieved: string, name?: string, note?: string}>, vies: callable(string): (array<string, mixed>|null)} */
function irishHarvestFixture(): array
{
    $confirmed = static fn (string $name): array => ['isValid' => true, 'userError' => 'VALID', 'requestDate' => '2026-10-23T09:00:00.000Z', 'name' => $name];
    $replies = [
        '1000001T' => $confirmed('ALPHA FIXTURE LIMITED'),
        '1000002W' => $confirmed('NOT REACHED'),                         // its source name states no legal form
        '1000003A' => ['isValid' => false, 'userError' => 'INVALID', 'requestDate' => '2026-10-23T09:00:00.000Z'],
        '1000004B' => ['isValid' => false, 'userError' => 'MS_UNAVAILABLE', 'requestDate' => '2026-10-23T09:00:00.000Z'],
        '1000005C' => $confirmed('A FIXTURE PERSON'),                    // VIES names no legal form
        '10000006AB' => $confirmed('EPSILON FIXTURE UC'),                // 8-digit body: IE\Vat's own rules reject it
        '1000007DH' => $confirmed('---'),                                // name withheld: falls back to the source's
        '1000008EH' => $confirmed('---'),                                // withheld, and the carried row has no name
    ];
    $row = static fn (string $name): array => ['source_url' => 'https://www.revenue.ie/fixture', 'retrieved' => '2026-07-20', 'name' => $name];

    return [
        'carried' => [
            '1000001T' => $row('Alpha Fixture Limited'),
            '1000002W' => $row('Fixture Plumbing Services'),
            '1000003A' => $row('Beta Fixture DAC'),
            '1000004B' => $row('Gamma Fixture PLC'),
            '1000005C' => $row('Delta Fixture Ltd'),
            '10000006AB' => $row('Epsilon Fixture UC'),
            '1000007DH' => $row('Eta Fixture CLG'),
            '123' => $row('Zeta Fixture Limited'),
            '1000008EH' => ['source_url' => 'https://www.revenue.ie/fixture', 'retrieved' => '2026-07-20', 'note' => 'carried'],
            '1000009FH' => $row('Fixture Sole Trading'),
        ],
        'vies' => static fn (string $number): ?array => $replies[$number] ?? null,
    ];
}

it('keeps exactly the candidates no screen refuses, and counts every refusal by its screen', function (): void {
    $fixture = irishHarvestFixture();

    $harvest = IrishVatHarvest::build($fixture['carried'], $fixture['vies'], '2026-10-23');

    expect(array_keys($harvest['evidence']))->toBe(['10000006AB', '1000001T', '1000007DH'])
        ->and($harvest['counts'])->toBe([
            'carried' => 10,
            'carried_name_not_a_legal_entity' => 2,    // 1000002W, 1000009FH
            'implausible' => 1,                        // 123
            'asked' => 7,                              // 3 kept + the 4 refused below
            'vies_indeterminate' => 1,                 // 1000004B: a non-answer, read neither way
            'vies_not_registered' => 1,                // 1000003A
            'vies_name_not_a_legal_entity' => 2,       // 1000005C by VIES's name; 1000008EH withheld with no source name
            'kept' => 3,
        ]);
});

it('records where each kept number was found and what VIES said, and nothing about its holder', function (): void {
    $fixture = irishHarvestFixture();
    $harvest = IrishVatHarvest::build($fixture['carried'], $fixture['vies'], '2026-10-23');

    expect($harvest['evidence']['1000001T'])->toBe([
        'source_url' => 'https://www.revenue.ie/fixture',
        'retrieved' => '2026-07-20',
        'vies' => ['isValid' => true, 'userError' => 'VALID', 'requestDate' => '2026-10-23T09:00:00.000Z'],
    ]);
    expect((string) json_encode($harvest))->not->toContain('FIXTURE')
        ->and((string) json_encode($harvest))->not->toContain('Fixture');
});

it('builds a corpus the reality gate accepts', function (): void {
    $fixture = irishHarvestFixture();
    $harvest = IrishVatHarvest::build($fixture['carried'], $fixture['vies'], '2026-10-23');
    $corpus = IrishVatHarvest::toCorpus($harvest, '2026-10-23', 0);

    expect($corpus)->toBeInstanceOf(RealityCorpus::class)
        ->and($corpus->values)->toBe(['10000006AB', '1000001T', '1000007DH'])
        ->and($corpus->source['census'])->toBe('3 values: 1 of 8 characters, 1 of 9 characters, 1 of 10 characters. Second letter of the 9-character (seven digits, check letter, second letter) values: H=1.');
});

it('keeps the committed corpus\'s census a description of the values it holds', function (): void {
    foreach (RealityCorpus::forIdentifier(Stdnum\IE\Vat::class) as $corpus) {
        if ($corpus->expectation === RealityCorpus::EXPECT_ISSUED) {
            expect($corpus->source['census'])->toBe(IrishVatHarvest::census($corpus->values));
        }
    }
});

it('reads a legal form or a public body in a name, and nothing else', function (string $name, bool $entity): void {
    expect(IrishVatHarvest::namesALegalEntity($name))->toBe($entity);
})->with([
    ['ACME FIXTURE LIMITED', true],
    ['Acme Fixture Ltd.', true],
    ['ACME FIXTURE DESIGNATED ACTIVITY COMPANY', true],
    ['Acme Fixture Teoranta', true],
    ['DUBLIN CITY COUNCIL', true],
    ['Fixture Plumbing Services', false],
    ['Fixture Solutions', false],
    ['A FIXTURE PERSON', false],
    ['Fixture Group Ireland', false],
]);
