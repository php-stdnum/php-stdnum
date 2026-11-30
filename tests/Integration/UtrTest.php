<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\GB\CompanyNumber;
use Stdnum\GB\Nino;
use Stdnum\GB\Utr;
use Stdnum\GB\Vat;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Registry\Registry;
use Stdnum\Registry\UnsupportedIdentifiers;
use Stdnum\Tests\Reality\VatRealityRouting;
use Stdnum\Verification\ExistenceVerifiable;

it('keeps UTR and the other British identifier objects exact in selected codecs', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.utr');
    $utr = new Utr('2234567890');
    $codec = new IdentifierCodec('gb.utr');
    foreach ([
        'gb.company_number' => new CompanyNumber('00007312'),
        'gb.nino' => new Nino('AB123456A'),
        'gb.vat' => new Vat('GB012345620'),
    ] as $id => $other) {
        expect(fn () => $codec->parse($other))->toThrow(InputTypeException::class)
            ->and(fn () => (new IdentifierCodec($id))->parse($utr))->toThrow(InputTypeException::class);
    }
    expect($codec->parse($utr))->toBeInstanceOf(Utr::class)
        ->and(Registry::resolve('GB.UTR')['class'])->toBe(Utr::class);
});

it('preserves the ten digit UTR core with explicit masks and canonical output', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.utr');
    $codec = new IdentifierCodec('gb.utr');
    $presenter = new IdentifierPresenter();
    foreach ([
        // HMRC's illustrative example, not an issued personal record.
        ['2234567890', '2********0', '22345 67890'],
        // Synthetic all-zero body: sum zero, leading control two.
        ['2000000000', '2********0', '20000 00000'],
    ] as [$canonical, $masked, $separated]) {
        $object = $codec->parse('k'.$separated);
        expect($object::class)->toBe(Utr::class)->and($object->compact())->toBe($canonical)
            ->and($presenter->present($object, 'masked'))->toBe($masked)
            ->and($presenter->present($object, 'canonical'))->toBe($canonical)
            ->and($presenter->present($object, 'separated'))->toBe($separated)
            ->and(json_encode($object, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($presenter->metadata($object, ['type', 'iso', 'kinds']))->toBe([
                'type' => 'gb.utr', 'iso' => 'GB', 'kinds' => ['tax'],
            ]);
        foreach (['raw', 'separated'] as $format) {
            expect($codec->parse($presenter->present($object, $format))->compact())->toBe($canonical);
        }
    }
    expect($presenter->nullable(null))->toBeNull();
});

it('declares the longer UTR presentation gap without truncating a core from it', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.utr');
    foreach (['2234567890000', '0002234567890', 'k2234567890000', '2234567890000k'] as $input) {
        expect(UnsupportedIdentifiers::isDeclaredClass(Utr::class, $input))->toBeTrue()
            ->and((new IdentifierCodec('gb.utr'))->check($input))->toBe(GenericInvalidReason::UnsupportedIdentifierClass);
    }
});

it('detects UTR only as structural tax checksum evidence and excludes it from VIES', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.utr');
    foreach (['2234567890', 'k22345 67890', '2234567890K'] as $input) {
        $candidates = Stdnum\Stdnum::detect($input, Scope::country(Iso::GB));
        $utrs = array_values(array_filter($candidates->all(), static fn ($candidate): bool => $candidate->id === Utr::class));
        expect($utrs)->toHaveCount(1)->and($utrs[0]->corroborations)->toBe([Corroboration::Checksum])
            ->and($utrs[0]->parsed->compact())->toBe('2234567890');
    }
    expect(is_a(Utr::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Utr::class, ExistenceVerifiable::class, true))->toBeFalse()
        ->and(VatRealityRouting::viesEligible(Utr::class))->toBeFalse()
        ->and(Stdnum\EU\Vat::isValid('GB2234567890'))->toBeFalse();
});
