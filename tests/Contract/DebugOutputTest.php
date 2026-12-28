<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Detection\Candidate;
use Stdnum\Detection\Scope;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;

it('keeps a personal number out of print_r() and var_dump()', function (string $class, string $iso): void {
    $number = IdentifierSamples::all()[$class]['canonical'];
    $now = IdentifierSamples::now();
    $object = (new IdentifierCodec($class, now: $now))->parse($number);
    $candidates = array_filter(
        iterator_to_array(Stdnum::detect($number, Scope::country(Iso::from($iso)), $now)),
        static fn (Candidate $candidate): bool => $candidate->id === $class,
    );
    expect($object->value())->toBe($number)
        ->and($candidates)->toHaveCount(1)
        // Fields read from the number, such as a birth date, stay out as well.
        ->and(print_r($object, true))->toBe("{$class} Object\n(\n)\n");

    foreach ([$object, [$object], ...$candidates] as $subject) {
        ob_start();
        var_dump($subject);
        $dump = ob_get_clean();
        expect(print_r($subject, true))->toContain("{$class} Object")->not->toContain($number)
            ->and($dump)->toContain("object({$class})")->not->toContain($number);
    }
})->with(function (): iterable {
    // VAT numbers stay visible, because businesses print them on invoices. A UTR belongs
    // to a person or a company, and the registry lists it only as a tax number.
    foreach (Registry::all() as $entry) {
        $kinds = Registry::kindsOf($entry);
        if ($entry['id'] === 'gb.utr' || (in_array(Kind::Person->value, $kinds, true) && ! in_array(Kind::Vat->value, $kinds, true))) {
            yield $entry['id'] => [$entry['class'], $entry['iso']];
        }
    }
});
