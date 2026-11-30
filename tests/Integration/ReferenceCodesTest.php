<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DE\Wkn;
use Stdnum\Detection\Scope;
use Stdnum\Global\Cfi;
use Stdnum\Global\Mic;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;

it('registers CFI and MIC independently as global securities reference codes', function (): void {
    foreach ([['global.cfi', Cfi::class, 'ESVUFR'], ['global.mic', Mic::class, 'ABCD']] as [$id, $class, $sample]) {
        expect(class_exists($class))->toBeTrue();
        $row = Registry::resolve($id);
        expect($row['class'])->toBe($class)->and($row['iso'])->toBeNull()
            ->and($row['scheme'])->toBe('global')->and($row['kind'])->toBe('security')
            ->and(Registry::idFor($class))->toBe($id)->and($class::corroboration())->toBe([]);
        foreach ([Scope::global(), Scope::kind(Kind::Security), Scope::everything()] as $scope) {
            $matches = array_values(array_filter(Stdnum::detect($sample, $scope)->all(), static fn ($candidate): bool => $candidate->id === $class));
            expect($matches)->toHaveCount(1)->and($matches[0]->parsed?->compact())->toBe($sample)
                ->and($matches[0]->corroborations)->toBe([]);
        }
        expect(array_column(Scope::country(Iso::DE)->resolve(), 'class'))->not->toContain($class);
    }
});

it('normalizes reference text and fully masks it through the generic codec and presenter', function (): void {
    $presenter = new IdentifierPresenter();
    foreach ([['global.cfi', Cfi::class, 'ESVUFR'], ['global.mic', Mic::class, 'ABCD']] as [$id, $class, $sample]) {
        expect(class_exists($class))->toBeTrue();
        $codec = new IdentifierCodec($id);
        $number = $codec->parse(" \t".strtolower($sample)."\r\n");
        expect($number)->toBeInstanceOf($class)->and($number->compact())->toBe($sample)
            ->and($presenter->present($number, 'masked'))->toBe(str_repeat('*', strlen($sample)))
            ->and($presenter->present($number, 'canonical'))->toBe($sample)
            ->and($codec->parse($number))->toBeInstanceOf($class)
            ->and($codec->parse($number)->compact())->toBe($sample)
            ->and($codec->check(substr_replace($sample, '-', 1, 1)))->not->toBeNull();
    }
});

it('does not coerce different reference code objects into one another', function (): void {
    expect(class_exists(Cfi::class))->toBeTrue()->and(class_exists(Mic::class))->toBeTrue();
    foreach ([['global.cfi', Mic::parse('ABCD')], ['global.mic', Cfi::parse('ESVUFR')]] as [$id, $other]) {
        expect(fn () => (new IdentifierCodec($id))->parse($other))->toThrow(InputTypeException::class);
    }
});

it('exposes short reference code collisions using the existing evidence and stable order', function (): void {
    expect(class_exists(Cfi::class))->toBeTrue()->and(class_exists(Mic::class))->toBeTrue();
    $cfi = Stdnum::detect('ESVUFR', Scope::kind(Kind::Security));
    expect(array_column($cfi->all(), 'id'))->toBe([Wkn::class, Cfi::class])
        ->and($cfi->isAmbiguous())->toBeTrue()->and($cfi->best())->toBeNull();
    foreach ($cfi->all() as $candidate) {
        expect($candidate->corroborations)->toBe([]);
    }
    // Significant zeroes survive broad detection; the new MIC has format only.
    $mic = array_values(array_filter(Stdnum::detect('0000', Scope::everything())->all(), static fn ($candidate): bool => $candidate->id === Mic::class));
    expect($mic)->toHaveCount(1)->and($mic[0]->corroborations)->toBe([])
        ->and($mic[0]->parsed?->value())->toBe('0000');
});
