<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Support\VatSeparators;

/*
 * The same VAT value must produce the same verdict through every public
 * entry point, whatever separators it is written with.
 *
 * The cases come from the issued corpora. The registry check covers every registered
 * national VAT type, crossed with every separator promised by Vat and online verification. The
 * previous drift test hard-coded DE, FR and IE and therefore could not see that
 * IT\PartitaIva stripped a different set from the dispatcher -- `IT0636.3391001`
 * was valid dispatched and invalid nationally, and detection under
 * Scope::country(IT) returned nothing at all.
 */

/**
 * @param list<string> $separators
 * @return list<array{string, class-string, string, string}>
 */
function vatSeparatorCases(array $separators): array
{
    $cases = [];

    foreach (glob(dirname(__DIR__).'/Reality/corpora/*-vat-issued.json') ?: [] as $corpus) {
        /** @var array{country: string, identifier: class-string, values: list<string>} $decoded */
        $decoded = json_decode((string) file_get_contents($corpus), true, 512, JSON_THROW_ON_ERROR);
        $class = $decoded['identifier'];
        $iso = $decoded['country'];
        $sample = $decoded['values'][0] ?? null;
        if (basename($corpus) !== strtolower($iso).'-vat-issued.json'
            || ! is_subclass_of($class, NationalVatNumber::class) || ! is_string($sample)) {
            continue;
        }

        foreach ($separators as $separator) {
            $cases[] = [$iso, $class, $sample, $separator];
        }
    }

    return $cases;
}

$separators = [' ', '-', '.', '/', ',', ':'];
$dataset = [];
foreach (vatSeparatorCases($separators) as [$iso, $class, $sample, $separator]) {
    $dataset[sprintf('%s %s "%s"', $iso, $class, $separator)] = [$iso, $class, $sample, $separator];
}

it('lists the six VAT presentation separators and strips each one', function () use ($separators, $dataset): void {
    $registered = [];
    foreach (Registry::byKind(Kind::Vat) as $entry) {
        if ($entry['iso'] !== null && is_subclass_of($entry['class'], NationalVatNumber::class)
            && is_file(dirname(__DIR__).'/Reality/corpora/'.strtolower($entry['iso']).'-vat-issued.json')) {
            $registered[] = $entry['class'];
        }
    }
    expect(array_values(array_unique(array_column($dataset, 1))))->toBe($registered);
    expect(VatSeparators::characters())->toEqualCanonicalizing($separators);
    foreach ($separators as $separator) {
        expect(VatSeparators::strip('a'.$separator.'b'))->toBe('AB');
    }
});

it('gives the same verdict nationally and through the dispatcher, for every separator', function (
    string $iso,
    string $class,
    string $sample,
    string $separator,
): void {
    // Insert the separator mid-number, where a real printed form would put it.
    $split = intdiv(strlen($sample), 2);
    $written = substr($sample, 0, $split).$separator.substr($sample, $split);

    $prefix = $iso === 'GR' ? 'EL' : $iso;

    expect($class::isValid($written))->toBeTrue(sprintf(
        '%s rejected "%s" nationally but the plain value validates',
        $class,
        $written,
    ));

    expect(\Stdnum\EU\Vat::isValid($prefix.$written))->toBeTrue(sprintf(
        'the dispatcher rejected "%s"',
        $prefix.$written,
    ));
})->with($dataset);

it('detects the issuing country for a separated value, for every separator', function (
    string $iso,
    string $class,
    string $sample,
    string $separator,
): void {
    // The verdict is only half of it: the separator drift also made detection
    // under Scope::country(IT) return NO candidate for a value the dispatcher
    // validated, so a caller asking "whose number is this" got silence.
    $split = intdiv(strlen($sample), 2);
    $written = substr($sample, 0, $split).$separator.substr($sample, $split);

    $ids = array_map(
        fn (object $candidate): string => $candidate->id,
        Stdnum::detect($written, Scope::country(Iso::from($iso)))->all(),
    );

    expect($ids)->toContain($class);
})->with($dataset);
