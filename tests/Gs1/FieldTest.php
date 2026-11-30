<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Gs1\ElementString;
use Stdnum\Gs1\Internal\Fields;
use Stdnum\Gs1\InvalidElementStringException;
use Stdnum\Gs1\Validation;

require_once __DIR__.'/AcceptedMessage.php';

// General Specifications 26.0 §§3, 4.13, 7.9, 7.11. SSCC and GLN
// illustrations and zero-padded retail keys have independent scalar provenance.
it('qualifies dictionary components without normalising embedded data', function (): void {
    expect(class_exists(Fields::class))->toBeTrue();
    foreach ([
        ['00', '357123450000000015'], ['01', '00000095200002'], ['02', '00012345000058'],
        ['03', '09521101530001'], ['410', '9521234500018'], ['417', '9521234500018'],
        ['253', '9521234500018A0'], ['255', '952123450001800'],
        ['8003', '09521234500018PART'], ['8006', '095211015300010102'],
        ['8026', '000000952000020101'], ['3100', '000010'], ['3105', '000010'],
        ['11', '160200'], ['17', '240229'], ['7007', '240229240301'],
        ['7250', '20000229'], ['7251', '202402292359'], ['4324', '2612000000'],
        ['7003', '2512312359'], ['8008', '26010123'], ['8008', '260101235959'],
        ['4321', '1'], ['4322', '0'], ['4330', '000012-'], ['4331', '000012'],
        ['7252', '9'], ['8001', '00010000100190'], ['8011', '1'],
        ['401', '1234ab'], ['8010', '0000#-/AZ'], ['8030', '-_90zA'], ['8030', 'AA=='],
        ['90', '!"%&\'()*+,-./:;<=>?AZ_az09'], ['8040', '260531793113837'], ['8041', '260531793113837'],
    ] as [$ai, $data]) {
        expect(gs1AcceptedElements([[$ai, $data]], Validation::Qualified)->elements())->toBe([[$ai, $data]]);
    }
});

it('requires an ITIP piece number between one and the two-digit total', function (string $ai): void {
    // The GS1 Syntax Dictionary gives both AIs a GTIN-14 and an N4 pieceoftotal.
    // Keep the total at 10 so that its leading 1 cannot be read as part of the piece.
    $gtin = '00000095200002';
    foreach (['0110', '1010'] as $suffix) {
        $elements = [[$ai, $gtin.$suffix]];
        expect(gs1AcceptedElements($elements, Validation::Qualified)->elements())->toBe($elements);
    }
    foreach (['0010', '1110'] as $suffix) {
        expect(fn () => ElementString::fromElements([[$ai, $gtin.$suffix]], Validation::Qualified))
            ->toThrow(function (InvalidElementStringException $error): void {
                expect($error->reason)->toBe(GenericInvalidReason::InvalidComponent);
            });
    }
})->with(['ITIP' => ['8006'], 'ITIP CONTENT' => ['8026']]);

it('distinguishes invalid structured values from unavailable semantic checks', function (): void {
    foreach ([
        ['00', '357123450000000016', GenericInvalidReason::InvalidChecksum],
        ['01', '00000095200003', GenericInvalidReason::InvalidChecksum],
        ['02', '00012345000059', GenericInvalidReason::InvalidChecksum],
        ['03', '09521101530002', GenericInvalidReason::InvalidChecksum],
        ['416', '9521234500019', GenericInvalidReason::InvalidChecksum],
        ['253', '9521234500019ABC', GenericInvalidReason::InvalidChecksum],
        ['8006', '000000952000030102', GenericInvalidReason::InvalidChecksum],
        ['8006', '000000952000020002', GenericInvalidReason::InvalidComponent],
        ['8006', '000000952000020201', GenericInvalidReason::InvalidComponent],
        ['8003', '19521234500018', GenericInvalidReason::InvalidComponent],
        ['01', ' 0000095200002', GenericInvalidReason::InvalidFormat],
        ['01', '95200002', GenericInvalidReason::InvalidLength],
        ['01', '000000952000020', GenericInvalidReason::InvalidLength],
        ['7250', '19000229', GenericInvalidReason::InvalidDate],
        ['7007', '260200', GenericInvalidReason::InvalidDate],
        ['7007', '240229260229', GenericInvalidReason::InvalidDate],
        ['11', '250000', GenericInvalidReason::InvalidDate],
        ['17', '261300', GenericInvalidReason::InvalidDate],
        ['7003', '2512312400', GenericInvalidReason::InvalidComponent],
        ['4324', '2612000060', GenericInvalidReason::InvalidComponent],
        ['8008', '26010124', GenericInvalidReason::InvalidComponent],
        ['8008', '2601010060', GenericInvalidReason::InvalidComponent],
        ['8008', '260101000060', GenericInvalidReason::InvalidComponent],
        ['4321', '2', GenericInvalidReason::InvalidComponent],
        ['7252', '3', GenericInvalidReason::InvalidComponent],
        ['4330', '000012+', GenericInvalidReason::InvalidComponent],
        ['8011', '01', GenericInvalidReason::InvalidComponent],
        ['8010', 'ABC1', GenericInvalidReason::InvalidComponent],
        ['401', '123', GenericInvalidReason::InvalidComponent],
        ['8001', '00000000100190', GenericInvalidReason::InvalidComponent],
        ['8001', '00010000100120', GenericInvalidReason::InvalidComponent],
        ['8040', '260531793113838', GenericInvalidReason::InvalidChecksum],
        ['8041', '260531793113838', GenericInvalidReason::InvalidChecksum],
        ['8010', '0000a', GenericInvalidReason::InvalidFormat],
        ['90', '[GS]', GenericInvalidReason::InvalidFormat],
        ['8030', 'AA/+', GenericInvalidReason::InvalidFormat],
        ['8030', 'a==', GenericInvalidReason::InvalidFormat],
        ['8030', 'A=B', GenericInvalidReason::InvalidFormat],
        ['8007', 'ABCD', GenericInvalidReason::UnsupportedIdentifierClass],
        ['4307', 'ZZ', GenericInvalidReason::InvalidComponent],
        ['3106', '000001', GenericInvalidReason::UnsupportedIdentifierClass],
    ] as [$ai, $data, $reason]) {
        try {
            ElementString::fromElements([[$ai, $data]], Validation::Qualified);
            test()->fail('Field should be refused: '.$ai);
        } catch (InvalidElementStringException $error) {
            expect($error->reason)->toBe($reason, $ai)
                ->and($error->getMessage())->toBe('GS1 element string refused ('.$reason->value.').')
                ->and($error->getPrevious())->toBeNull();
        }
    }
});

it('qualifies only exclusions and repetitions visible on the physical item', function (): void {
    $item = [['01', '00000095200002'], ['3102', '000021'], ['3102', '000021']];
    expect(gs1AcceptedElements($item, Validation::Qualified)->elements())->toBe($item);
    foreach ([
        [...$item, ['3103', '000021']], [...$item, ['3102', '000022']],
        [['01', '00000095200002'], ['02', '00000095200002']],
        [['02', '00000095200002'], ['01', '00000095200002']],
    ] as $conflict) {
        expect(fn () => ElementString::fromElements($conflict, Validation::Qualified))
            ->toThrow(InvalidElementStringException::class);
        expect(gs1AcceptedElements($conflict, Validation::Structural)->elements())->toBe($conflict);
    }
    expect(gs1AcceptedElements([['4307', 'ZZ']], Validation::Structural)->elements())->toBe([['4307', 'ZZ']]);
});

it('checks the qualified coordinate, escape and birth-sequence components at their boundaries', function (): void {
    foreach ([['4309', '00000000000000000000'], ['4309', '18000000003600000000'],
        ['7258', '9/9'], ['7258', '1/2'], ['4300', 'PARCEL%2f%2F']] as $pair) {
        expect(gs1AcceptedElements([$pair], Validation::Qualified)->elements())->toBe([$pair]);
    }
    foreach ([['4309', '18000000010000000000'], ['4309', '00000000003600000001'],
        ['7258', '0/2'], ['7258', '2/1'], ['7258', '1-2'], ['7258', 'A/A'],
        ['4300', 'X%FG'], ['4300', '%'], ['4300', '%0']] as $pair) {
        try {
            ElementString::fromElements([$pair], Validation::Qualified);
            test()->fail('Expected the qualified component rule to reject the synthetic field.');
        } catch (InvalidElementStringException $e) {
            expect($e->reason)->toBe(GenericInvalidReason::InvalidComponent);
        }
    }
});

it('qualifies the named key roles, century leap rules and numeric component alternatives', function (): void {
    // GS1 §7.9.1 synthetic bodies with one unit in the rightmost or penultimate body position.
    foreach (['410', '411', '412', '413', '414', '415', '416', '417'] as $ai) {
        $pair = [$ai, '0000000000017'];
        expect(gs1AcceptedElements([$pair], Validation::Qualified)->elements())->toBe([$pair]);
    }
    foreach ([['402', '00000000000000017'], ['8017', '000000000000000017'], ['8018', '000000000000000109'],
        ['7250', '00000229'], ['7250', '00040229'], ['7250', '16000229'], ['17', '000229'], ['17', '960229'],
        ['8001', '00010000100100'], ['8001', '00010000100110'], ['7252', '0'], ['7252', '1'], ['7252', '2'],
        ['8006', '000000952000021019'], ['8011', '10']] as $pair) {
        expect(gs1AcceptedElements([$pair], Validation::Qualified)->elements())->toBe([$pair]);
    }
    foreach ([['402', '00000000000000019'], ['8017', '000000000000000019'],
        ['8018', '000000000000000107'], ['7250', '01000229'], ['17', '010229'],
        ['8006', '000000952000022019']] as $pair) {
        expect(fn () => ElementString::fromElements([$pair], Validation::Qualified))
            ->toThrow(InvalidElementStringException::class);
    }
});
