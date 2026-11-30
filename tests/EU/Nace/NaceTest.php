<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Detection\Scope;
use Stdnum\EU\Internal\NaceCatalog;
use Stdnum\EU\InvalidNaceRev21Exception;
use Stdnum\EU\InvalidNaceRev2Exception;
use Stdnum\EU\NaceFormat;
use Stdnum\EU\NaceRev2;
use Stdnum\EU\NaceRev21;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\InvalidNumberException;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

dataset('NACE enacted editions', [
    'Rev. 2' => [NaceRev2::class, InvalidNaceRev2Exception::class, '47.19', '47.12', 'U', 'Retail sale via mail order houses or via Internet'],
    'Rev. 2.1' => [NaceRev21::class, InvalidNaceRev21Exception::class, '47.12', '47.19', 'V', 'Intermediation service activities for non-specialised retail sale'],
]);

// Enacted Annex I to 1893/2006, independently read in the UK National Archives,
// and the replacement annex to 2023/137, independently read in the Spanish BOE.
// English 47.91 titles cross-checked with the English legal texts (NACE classification and edition identity).
it('reads NACE levels, parents and the edition-specific retail meaning', function (string $class, string $exception, string $member, string $absent, string $lastSection, string $retail): void {
    expect(class_exists($class))->toBeTrue();
    foreach ([['A', 'section', null], ['01', 'division', 'A'], ['01.1', 'group', '01'],
        ['01.11', 'class', '01.1'], ['47', 'division', 'G'], [$member, 'class', '47.1'],
        ['47.91', 'class', '47.9'], ['99', 'division', $lastSection], [$lastSection, 'section', null]] as [$code, $level, $parent]) {
        $value = $class::parse($code);
        expect($value)->toBeInstanceOf(SemanticExtractor::class)
            ->and($value->level())->toBe($level)->and($value->parentCode())->toBe($parent)
            ->and($value->value)->toBe($code)->and($value->value())->toBe($code)
            ->and($value->compact())->toBe($code)->and($value->format())->toBe($code)
            ->and($value->format(NaceFormat::Raw))->toBe($code)
            ->and($value->format(NaceFormat::Masked))->toBe(str_repeat('*', strlen($code)))
            ->and((string) $value)->toBe($code)->and(json_decode(json_encode($value, JSON_THROW_ON_ERROR)))->toBe($code)
            ->and($class::tryParse($code)?->value())->toBe($code)->and($class::isValid($code))->toBeTrue()
            ->and($class::check($code))->toBeNull();
    }
    expect($class::parse('47.91')->label())->toBe($retail)
        ->and($class::corroboration())->toBe([Corroboration::RegionTable]);
})->with('NACE enacted editions');

it('rejects NACE nonmembers, malformed spellings and combined headings through every entry point', function (string $class, string $exception, string $member, string $absent): void {
    expect(class_exists($class))->toBeTrue();
    foreach ([
        [str_repeat('1', 129), InputRejection::TooLarge],
        [str_repeat('1', 128), GenericInvalidReason::InvalidLength],
        ['', GenericInvalidReason::InvalidFormat], ['.', GenericInvalidReason::InvalidFormat],
        ['a', GenericInvalidReason::InvalidFormat], ['01.11 ', GenericInvalidReason::InvalidFormat],
        [' 47.91', GenericInvalidReason::InvalidFormat], ['A01', GenericInvalidReason::InvalidFormat],
        ['G 47.91', GenericInvalidReason::InvalidFormat], ['01,11', GenericInvalidReason::InvalidFormat],
        ['01..1', GenericInvalidReason::InvalidFormat], ['０１', GenericInvalidReason::InvalidFormat],
        ['01.11'.chr(0), GenericInvalidReason::InvalidFormat], ['A'.chr(10), GenericInvalidReason::InvalidFormat],
        ['0', GenericInvalidReason::InvalidLength], ['0111', GenericInvalidReason::InvalidLength],
        ['01.111', GenericInvalidReason::InvalidLength], ['AB', GenericInvalidReason::InvalidLength],
        ['00', GenericInvalidReason::InvalidComponent], ['04', GenericInvalidReason::InvalidComponent],
        ['Z', GenericInvalidReason::InvalidComponent], ['00.0', GenericInvalidReason::InvalidComponent],
        ['99.99', GenericInvalidReason::InvalidComponent], [$absent, GenericInvalidReason::InvalidComponent],
    ] as [$input, $reason]) {
        expect($class::check($input))->toBe($reason)->and($class::isValid($input))->toBeFalse()
            ->and($class::tryParse($input))->toBeNull();
        try {
            $class::parse($input);
            test()->fail('Accepted an invalid NACE spelling or an unlisted code.');
        } catch (InvalidNumberException $failure) {
            expect($failure::class)->toBe($exception)->and($failure->reason)->toBe($reason);
            if (strlen($input) <= 128) {
                expect($failure->value)->toBe($input);
            }
        }
    }
})->with('NACE enacted editions');

it('checks the independently adjudicated NACE edition corpus', function (string $class, string $file): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/'.$file);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect($class::check($row['input']))->toBe($reason)
            ->and($class::isValid($row['input']))->toBe($row['valid']);
    }
})->with([
    [NaceRev2::class, 'eu-nacerev2.json'],
    [NaceRev21::class, 'eu-nacerev21.json'],
]);

// Independent uint32 mulberry32 draws indexed into the enacted annex rows in
// publication order. These include both endpoints and a leading-zero division.
it('samples the immutable NACE edition in legal order without changing the seeded MT stream', function (string $class, array $anchors): void {
    expect(class_exists($class))->toBeTrue()->and(is_subclass_of($class, Fakeable::class))->toBeTrue();
    mt_srand(54321);
    $expected = mt_rand();
    mt_srand(54321);
    foreach ($anchors as $seed => $expectedCode) {
        foreach ([new DateTimeImmutable('1900-01-01'), new DateTimeImmutable('2099-12-31')] as $clock) {
            $value = $class::fake(seed: $seed, now: $clock);
            expect($value::class)->toBe($class)->and($value->compact())->toBe($expectedCode)
                ->and($class::check($expectedCode))->toBeNull()
                ->and($class::fake(seed: $seed + 4_294_967_296)->compact())->toBe($expectedCode);
        }
    }
    expect(mt_rand())->toBe($expected);
})->with([
    [NaceRev2::class, [0 => '23.7', 1 => '49.10', 42 => '47.6', -1 => '85.31', 1216 => 'A', 43 => '99.00', 781 => '01', 158 => '10']],
    [NaceRev21::class, [0 => '24.31', 1 => '52.1', 42 => '49.3', -1 => '86.94', 1216 => 'A', 43 => '99.00', 1570 => '01', 510 => '10']],
]);

it('retains both NACE editions for a shared code and resolves exclusive codes to their own edition', function (): void {
    expect(class_exists(NaceRev2::class))->toBeTrue()->and(class_exists(NaceRev21::class))->toBeTrue();
    $scope = Scope::kind(Kind::EconomicActivity);
    expect(array_column(Registry::byKind(Kind::EconomicActivity), 'id'))->toBe(['eu.nace_rev2', 'eu.nace_rev2_1', 'ro.caen_rev2', 'ro.caen_rev3', 'us.naics_2022'])
        ->and(Registry::resolve('eu.nace_rev2')['class'])->toBe(NaceRev2::class)
        ->and(Registry::resolve('eu.nace_rev2_1')['class'])->toBe(NaceRev21::class)
        ->and(fn () => Registry::resolve('eu.nace'))->toThrow(InvalidArgumentException::class);
    $both = Stdnum::detect('47.91', $scope);
    expect($both->isAmbiguous())->toBeTrue()->and($both->best())->toBeNull()
        ->and(array_column($both->top(), 'id'))->toBe([NaceRev2::class, NaceRev21::class])
        ->and(Stdnum::detect('47.19', $scope)->best()?->id)->toBe(NaceRev2::class)
        ->and(Stdnum::detect('47.12', $scope)->best()?->id)->toBe(NaceRev21::class)
        ->and(Stdnum::detect('V', $scope)->best()?->id)->toBe(NaceRev21::class)
        ->and(Stdnum::detect('04', $scope)->isEmpty())->toBeTrue();
});

it('reuses a loaded NACE membership table and loads English headings on demand', function (): void {
    // Prime the same cache seam that tests/Pest.php resets. One real annex row
    // suffices to distinguish an in-memory lookup from another full file read.
    $cache = new ReflectionProperty(NaceCatalog::class, 'tables');
    $member = ['A' => null];
    $cache->setValue(null, ['nace-rev2' => $member]);
    $section = NaceRev2::parse('A');
    expect($cache->getValue())->toBe(['nace-rev2' => $member])
        ->and($section->parentCode())->toBeNull()
        ->and($section->label())->not->toBe('');
    expect(array_keys($cache->getValue()))->toBe(['nace-rev2', 'nace-rev2-labels']);
});
