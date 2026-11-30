<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Gln;
use Stdnum\Global\GlnFormat;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Sscc;
use Stdnum\Global\SsccFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;

function gs1KeyIntegrationSpecimens(): array
{
    // Algorithm-constructed zero bodies have weighted sum0 and decimal control0.
    // These are lexical/control witnesses, with no GS1 allocation or assignment claim.
    return [
        'GLN leading zeroes' => [Gln::class, 'global.gln', '0000000000000', '0***********0', GlnFormat::class],
        'SSCC leading extension zero' => [Sscc::class, 'global.sscc', '000000000000000000', '0****************0', SsccFormat::class],
    ];
}

it('retains the selected GS1 key and every zero through codec and masked presentation', function (string $class, string $id, string $canonical, string $masked, string $format): void {
    expect(class_exists($class))->toBeTrue();
    $codec = new IdentifierCodec($id);
    $number = $codec->parse(" \t".$canonical."\r\n");
    $presenter = new IdentifierPresenter();
    expect($number::class)->toBe($class)->and($number->value())->toBe($canonical)
        ->and($number->compact())->toBe($canonical)->and((string) $number)->toBe($canonical)
        ->and($codec->parse($number)::class)->toBe($class)
        ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($canonical, JSON_THROW_ON_ERROR))
        ->and($presenter->present($number, 'masked'))->toBe($masked)
        ->and($presenter->present($number, 'canonical'))->toBe($canonical)
        ->and($presenter->present($number, $format::Raw))->toBe($canonical)
        ->and($presenter->present($number, $format::Masked))->toBe($masked)
        ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => $id, 'iso' => null, 'scheme' => 'global', 'kinds' => ['object'],
        ])
        ->and(array_column($format::cases(), 'name'))->toBe(['Raw', 'Masked']);
    expect(fn () => $codec->parse(0))->toThrow(InputTypeException::class);
})->with(gs1KeyIntegrationSpecimens());

it('keeps numeric GLN and GTIN13 collision objects distinct at explicit codec boundaries', function (): void {
    expect(class_exists(Gln::class))->toBeTrue();
    // One source-verified GLN illustration also passes ordinary GTIN13 arithmetic.
    // GS1 General Specifications26.0, section1.4.2/page70: no trade item is inferred.
    $raw = '9521234500018';
    $gln = Gln::parse($raw);
    $gtin = Gtin13::parse($raw);
    expect($gln::class)->not->toBe($gtin::class)->and($gln->compact())->toBe($gtin->compact());
    foreach (['global.gln' => $gtin, 'global.gtin13' => $gln] as $id => $wrong) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('An explicit identifier type must not coerce a numerically overlapping object.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($raw);
        }
    }
    expect(fn () => (new IdentifierCodec('global.gln'))->parse(Sscc::parse('000000000000000000')))->toThrow(InputTypeException::class)
        ->and(fn () => (new IdentifierCodec('global.sscc'))->parse($gln))->toThrow(InputTypeException::class);
});

it('refuses barcode application identifiers and transport representations at the selected GS1 codec', function (string $class, string $id, string $canonical): void {
    expect(class_exists($class))->toBeTrue();
    $codec = new IdentifierCodec($id);
    $ai = $id === 'global.gln' ? '414' : '00';
    foreach ([
        '('.$ai.')'.$canonical, $ai.$canonical, ']C1'.$ai.$canonical,
        'https://id.gs1.org/'.$ai.'/'.$canonical, 'urn:epc:id:'.($ai === '00' ? 'sscc:' : 'sgln:').$canonical,
        substr($canonical, 0, 1).' '.substr($canonical, 1),
    ] as $input) {
        expect($codec->check($input))->not->toBeNull();
    }
})->with(array_map(static fn (array $row): array => array_slice($row, 0, 3), gs1KeyIntegrationSpecimens()));
