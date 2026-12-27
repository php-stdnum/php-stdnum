<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Support\Mask;
use Stdnum\Tests\Contract\InvalidInputs;

/*
 * What a mask may leave visible, for every registered type (Privacy and disclosure).
 *
 * A mask with asterisks can still state a birth year, a sex or a place. This file
 * therefore compares the whole masked text with the positions reviewed below. The
 * types come from the registry, so a new type is checked without further edits. It
 * fails when it shows a character that nobody reviewed.
 */

/**
 * The visible characters of each partial mask, as offsets into the value. Negative
 * offsets count from the end. A type that is not listed hides every character.
 *
 * Before you add a type, check what each visible character states about the holder.
 * Each personal exception would also need a separate decision and a regression test.
 *
 * @return array<string, list<int>>
 */
function visibleInMasks(): array
{
    return [
        // Bank accounts and cards: enough to recognise the own account or card.
        'global.iban' => [0, 1, -4, -3, -2, -1],
        'global.payment_card_pan' => [-4, -3, -2, -1],
        // Business and VAT numbers. The visible characters state no sex, birth date or region of a
        // person. The Dutch subnumber alone does not identify a sole trader.
        'at.vat' => [0, -2, -1],
        'au.acn' => [0, -1],
        'au.arbn' => [0, -1],
        'be.vat' => [-2, -1],
        'ca.business_number' => [0, -1],
        'ca.gst_hst' => [0, 9, 10, -1],
        'ca.trust_account_number' => [0, -1],
        'ch.uid' => [0, 1, 2, 3, -1],
        'ch.vat' => [0, 1, 2, 3, 11, 12, 13, 14, 15],
        'de.vat' => [-2, -1],
        'dk.vat' => [-2, -1],
        'ee.vat' => [-1],
        'eu.eori' => [0, 1],
        'fi.vat' => [-2, -1],
        'fr.siren' => [0, -1],
        'fr.siret' => [0, -1],
        'fr.vat' => [-3, -2, -1],
        'gb.company_number' => [0, -1],
        'gb.vat' => [0, 1, 2, -1],
        'global.bic' => [0, -1],
        'global.gln' => [0, -1],
        'global.lei' => [0, -1],
        'hu.vat' => [-1],
        'it.partita_iva' => [-1],
        'lt.vat' => [-1],
        'lu.legal_matricule' => [0, 1, 2, 3, 4, 5, -1],
        'lu.vat' => [-2, -1],
        'mt.vat' => [-2, -1],
        'nl.vat' => [-3, -2, -1],
        'no.organisasjonsnummer' => [0, -1],
        'no.vat' => [0, -4, -3, -2, -1],
        // Public codes for products, securities, publications, works and public identities.
        'global.gtin8' => [0, -1],
        'global.gtin12' => [0, -1],
        'global.gtin13' => [0, -1],
        'global.gtin14' => [0, -1],
        'global.isan' => [0, -1],
        'global.isbn10' => [0, -1],
        'global.isbn13' => [0, -1],
        'global.isin' => [0, -1],
        'global.ismn' => [0, -1],
        'global.isni' => [0, -1],
        'global.isrc' => [0, -1],
        'global.issn' => [0, -1],
        'global.iswc' => [0, -1],
        'global.orcid' => [0, -1],
        'global.sscc' => [0, -1],
        'global.visan' => [0, -1],
    ];
}

/** The masked text that the reviewed positions allow, built without the library. */
function reviewedMask(string $id, string $value): string
{
    $visible = match (true) {
        // The last characters of these accounts can state the identity number of the holder (IS), the type
        // of account and the position of the holder in it (BR) or the currency (MU, SC).
        $id === 'global.iban' && in_array(substr($value, 0, 2), ['BR', 'IS', 'MU', 'SC'], true) => [0, 1],
        // A Nordea personal account in Sweden can end with the personal number, a Polish individual tax
        // account with the PESEL and one zero, a Polish social insurance account with the tax number.
        $id === 'global.iban' && preg_match('/\A(?:SE3000000000|PL10100071222|PL60000002026)/', substr($value, 0, 2).substr($value, 4)) === 1 => [0, 1],
        // Government departments and health authorities: GBGD001, GBHA500.
        $id === 'gb.vat' && ctype_alpha($value[2]) => [0, 1, 2, 3],
        // Customs numbers may hold asterisks. A number of nothing else is hidden with its country.
        $id === 'eu.eori' && trim(substr($value, 2), '*') === '' => [],
        default => visibleInMasks()[$id] ?? [],
    };
    // One asterisk for each byte. The Mexican RFC counts its letter Ñ once.
    $masked = str_repeat('*', $id === 'mx.rfc' ? mb_strlen($value, 'UTF-8') : strlen($value));
    foreach ($visible as $offset) {
        if ($offset < strlen($value)) {
            $masked[$offset] = $value[$offset];
        }
    }

    return $masked;
}

/** @return list<string> Personal types with individually approved partial masks. */
function reviewedPersonalExceptions(): array
{
    return [];
}

/** What is wrong with a mask, or null. The text never repeats the value. */
function maskProblem(string $id, array $kinds, string $value, string $masked): ?string
{
    if (in_array(Kind::Person->value, $kinds, true) && isset(visibleInMasks()[$id]) && ! in_array($id, reviewedPersonalExceptions(), true)) {
        return "{$id} can belong to a person, so its mask must hide every character";
    }
    if (preg_replace('/[^*]/', '', $masked) === '' || $masked === $value) {
        return "{$id} returns its value under the name Masked";
    }
    $reviewed = reviewedMask($id, $value);
    if ($masked !== $reviewed) {
        $shape = static fn (string $text): string => (string) preg_replace('/[^*]/u', 'x', $text);

        return "{$id} shows {$shape($masked)}. The reviewed mask is {$shape($reviewed)}";
    }

    return null;
}

/**
 * Valid values of one type: its reviewed sample, the vectors of its own tests and values of
 * other lengths, because a mask can treat a short value or another layout differently.
 *
 * @param  class-string  $class
 * @return list<object>
 */
function maskSweepValues(string $id, string $class): array
{
    $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
    $options = in_array('now', array_map(static fn (ReflectionParameter $p): string => $p->getName(), (new ReflectionMethod($class, 'tryParse'))->getParameters()), true) ? ['now' => $now] : [];
    $parse = static function (string $value) use ($class, $options): ?object {
        try {
            return $class::tryParse($value, ...$options);
        } catch (Throwable) {
            return null;
        }
    };

    // Paths follow tests/<ISO>/<Type>/ or tests/<ISO>/<Type>Test.php, without the
    // repeated last name of namespaces such as RO\Cnp\Cnp.
    $parts = explode('\\', substr($class, 7));
    if (count($parts) >= 2 && end($parts) === $parts[count($parts) - 2]) {
        array_pop($parts);
    }
    $base = dirname(__DIR__).'/'.implode('/', $parts);
    $sample = InvalidInputs::SAMPLES[$class] ?? '';
    $candidates = [$sample];
    foreach (array_unique([$base.'Test.php', dirname($base).'/TestVectors.php', ...(glob($base.'/*.php') ?: []), ...(glob($base.'/*.json') ?: [])]) as $file) {
        $text = is_file($file) ? (string) file_get_contents($file) : '';
        if (str_ends_with($file, '.json')) {
            preg_match_all('/"([^"\\\\]+)"/', $text, $strings);
            array_push($candidates, ...$strings[1]);

            continue;
        }
        foreach (token_get_all($text) as $token) {
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $candidates[] = substr($token[1], 1, -1);
            }
        }
    }
    $values = array_values(array_filter(array_map($parse, array_unique($candidates))));

    // One value for each further length. Repeated digits with every control character, or a
    // run of digits put into the sample or taken out of it, are enough for most types.
    $letters = substr($sample, 0, strcspn($sample, '0123456789'));
    $lengths = [];
    $try = static function (string $value) use ($parse, &$values, &$lengths): void {
        $identifier = isset($lengths[strlen($value)]) ? null : $parse($value);
        if ($identifier !== null) {
            $lengths[strlen($value)] = true;
            $values[] = $identifier;
        }
    };
    foreach (moreMaskValues()[$id] ?? [] as $value) {
        $try($value);
    }
    for ($length = 1; $length <= 40; $length++) {
        foreach ([$letters, ''] as $start) {
            foreach (strlen($start) < $length ? ['1', '0', '2'] : [] as $digit) {
                foreach ([...range(0, 9), 'A', 'K', 'X'] as $control) {
                    $try($start.str_repeat($digit, $length - strlen($start) - 1).$control);
                }
            }
        }
        for ($at = 0; $at <= strlen($sample); $at++) {
            $try(substr_replace($sample, str_repeat('1', $length), $at, 0));
            $try(substr_replace($sample, '', $at, $length));
        }
    }

    return $values;
}

/**
 * Valid values whose length the rule above does not find. The list is not complete, because a
 * few types accept many lengths.
 *
 * @return array<string, list<string>>
 */
function moreMaskValues(): array
{
    return [
        'ao.passport' => ['KG0000000'],
        'at.businessid' => ['7454m', '11705p'],
        'bo.ci' => [str_repeat('1', 128)],
        'ca.qst' => ['NR00000000'],
        'cr.cpj' => [str_repeat('1', 128)],
        'de.leitweg_id' => ['04-86', '040110001234-111111111111111111111111111111-69'],
        'eu.eori' => ['SEt', 'ES_nss', 'GR000000', 'PL0000000'],
        'eu.vat' => ['RO19', 'RO191', 'RO1162', 'RO17436', 'RO507500', 'RO1153509'],
        'global.bitcoin' => ['bc1pqqqqqqqqne7r25', str_repeat('1', 21).'4oLvT2', 'mfWxJ45yp2SFn7UciZyNpvDKrzbhyfKrY8', 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4'],
        'global.doi' => array_map(static fn (int $n): string => '8/'.str_repeat('Y', $n), range(1, 126)),
        'global.iccid' => ['894000000000000006', '89401111111111111113'],
        'global.isil' => ['O-1', 'OCLC-11111111111'],
        'global.sepa_creditor_identifier' => ['FR72ZZZ123456', 'NL69ZZZ123456780000', 'AD81ZZZ1111111111111111111111111111'],
        'ng.rc' => [str_repeat('1', 128)],
        'py.cedula' => [str_repeat('1', 128)],
        'ro.onrc' => ['J1/1/73', 'F4/'.str_repeat('7', 122).'/96'],
        'tt.passport' => ['O100001'],
        'tz.passport' => ['A0000000'],
    ];
}

it('shows only the reviewed characters of a masked value', function (string $id): void {
    $entry = Registry::resolve($id);
    $presenter = new IdentifierPresenter();
    $values = maskSweepValues($id, $entry['class']);
    expect($values)->not->toBe([], "No value of {$id} could be parsed, so its mask was not checked.");

    $problems = [];
    foreach ($values as $identifier) {
        $texts = [$presenter->present($identifier, 'masked')];
        $format = ((new ReflectionMethod($identifier, 'format'))->getParameters()[0] ?? null)?->getType();
        $enum = $format instanceof ReflectionNamedType ? $format->getName() : '';
        // EU VAT has no native Masked case. Its default hides the entire value.
        if (defined($enum.'::Masked')) {
            $texts[] = $identifier->format(constant($enum.'::Masked'));
        }
        $texts[] = $identifier->mask();
        $texts[] = $identifier->mask(null);
        $size = mb_strlen($identifier->compact(), 'UTF-8');
        $hidden = str_repeat('*', $size);
        if ($identifier->mask($hidden) !== $hidden) {
            $problems[] = "{$id} did not hide every position";
        }
        foreach ($texts as $masked) {
            $problems[] = maskProblem($id, Registry::kindsOf($entry), $identifier->value(), $masked);
        }
    }

    expect(array_values(array_unique(array_filter($problems))))->toBe([]);
})->with(static fn (): array => array_column(Registry::all(), 'id', 'id'));

it('looks at more than one length and at every IBAN country', function (): void {
    $values = static fn (string $id): array => array_map(static fn (object $identifier): string => $identifier->value(), maskSweepValues($id, Registry::resolve($id)['class']));
    foreach (['bo.ci', 'cr.cpj', 'ng.rc', 'py.cedula', 'ro.onrc', 'global.doi'] as $id) {
        expect(array_map(strlen(...), $values($id)))->toContain(128);
    }
    expect(array_map(strlen(...), $values('global.bitcoin')))->toContain(18, 27, 34, 42);
    expect(array_map(strlen(...), $values('de.leitweg_id')))->toContain(46);
    expect(array_unique(array_map(strlen(...), $values('lk.nic'))))->toContain(10, 12)
        ->and(array_unique(array_map(static fn (string $value): string => substr($value, 0, 2), $values('global.iban'))))->toHaveCount(89);
});

it('requires separate approval for every partial mask of a personal type', function (): void {
    $kinds = [];
    foreach (Registry::all() as $entry) {
        $kinds[$entry['id']] = Registry::kindsOf($entry);
    }
    foreach (visibleInMasks() as $id => $visible) {
        expect($kinds)->toHaveKey($id)
            ->and($visible)->not->toBe([]);
        if (in_array(Kind::Person->value, $kinds[$id], true)) {
            expect(reviewedPersonalExceptions())->toContain($id);
        }
    }
});

it('reports a mask that shows more than the reviewed characters', function (): void {
    // Each of these masks holds asterisks and differs from its value.
    $person = [Kind::Person->value];
    expect(maskProblem('ro.cnp', $person, '2700925426704', '*************'))->toBeNull()
        ->and(maskProblem('ro.cnp', $person, '2700925426704', '2************'))->toContain('shows x************')
        ->and(maskProblem('ro.cnp', $person, '2700925426704', '*700925******'))->toContain('shows *xxxxxx******')
        ->and(maskProblem('new.type', [Kind::Company->value], '12345678', '******78'))->toContain('The reviewed mask is ********')
        ->and(maskProblem('global.iban', $person, 'DE00100000000000001234', 'DE****************1234'))->toContain('can belong to a person')
        ->and(maskProblem('fr.siren', [Kind::Company->value], '732829320', '73******0'))->toContain('shows xx******x')
        ->and(maskProblem('ro.vat', $person, '19', '19'))->toContain('returns its value');
});

it('hides a value entirely when the visible part would be all of it', function (): void {
    expect(Mask::revealTrailing('19', 2))->toBe('**')
        ->and(Mask::revealTrailing('190', 2))->toBe('*90')
        ->and(Mask::revealTrailing('1', 1))->toBe('*')
        ->and(Mask::window('12345', 0, 6))->toBe('*****')
        ->and(Mask::window('1234567890', 0, 0))->toBe('**********')
        // The length never changes, so a formatter can put separators back.
        ->and(strlen(Mask::window('1234567890', 1, 7)))->toBe(10)
        ->and(Mask::window('1234567890', 1, 7))->toBe('1*******90');
});

it('clamps either end of a mask window to the available characters', function (): void {
    expect(Mask::window('ABCD', -1, 1))->toBe('*BCD')
        ->and(Mask::window('ABCD', 2, 8))->toBe('AB**')
        ->and(Mask::revealTrailing('ABCD', 0))->toBe('****');
});
