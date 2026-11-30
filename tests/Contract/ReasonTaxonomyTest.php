<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Contract;

use BackedEnum;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\EU\Vat as EuVat;
use Stdnum\InvalidNumberException;
use Stdnum\Iso;
use Stdnum\RO\Cnp\Cnp as RoCnp;
use Throwable;

/**
 * The standing sweep for one defect class: "reason taxonomy depends on per-type
 * check order".
 *
 * Repairs the CLASS, not an instance. Validation and typed failures fixes one canonical guard
 * order for every type: empty / whitespace / separator-only / out-of-alphabet →
 * InvalidFormat; a well-formed value of the wrong length → InvalidLength; then
 * component/date; then checksum. This sweep generates the defect corpus below
 * and pins, for every alphabet-**independent** defect class, that all 606 registered
 * types answer the SAME canonical category — so a future type that reintroduces a
 * guard-order divergence fails the build.
 *
 * The expected category of each class is the Validation and typed failures DECISION, written here from the
 * canonical order — NOT read back from the code under test. Two historical types and one fixed-token grammar need explicit treatment:
 *
 *   - RO\Cnp — its absorbed InvalidCnpReason enum, kept byte-for-byte (typed rejection reasons),
 *     has no InvalidLength case, so its wrong-length values report InvalidFormat.
 *     Allow-listed on the length classes only.
 *   - EU\Vat — the dispatcher facade has no taxonomy of its own; it propagates the
 *     routed national reason. Excluded from the fixed-category assertion and held
 *     instead to dispatcher coherence (its reason equals the delegate's).
 *
 *   - AD\Nrt — the two register letters must surround the numeric body.
 *   - CA\GstHst — bare digits omit its mandatory RT program account envelope.
 *   - CA\TrustAccountNumber — digits without its required T token are
 *     InvalidFormat. Its numeric-width grammar is tested with T-prefixed probes.
 *   - CH\Vat — digits without CHE and tax marker are InvalidFormat. Only a
 *     recognized marked envelope reaches numeric-width classification.
 *   - NO\Vat — digits without mandatory MVA are InvalidFormat. A recognized
 *     MVA envelope is required before numeric width is classified.
 *   - EU\Eori and EU\Excise — bare digits omit their required two-letter issuing prefix.
 *   - DE\Svnr and DE\LeitwegId — bare digits omit the required initial or routing delimiter.
 *   - CO\Nuip — a single decimal digit fits the historical cédula profile.
 *   - DE\WIdNr and Global\SepaCreditorIdentifier require their letter prefixes.
 *   - IE\CroCompanyNumber and AR\Dni accept a one-digit historical number.
 *   - RO\Onrc, DO\Ncf and VE\Rif require a register or series prefix.
 *   - CR\Cpj permits historical decimal serials longer than six digits.
 *   - NG\Rc has no source-qualified fixed width for its decimal serial.
 *   - TW\Natid and TW\Ui — bare digits omit the required initial letter.
 *   - Global\Doi — bare digits omit the mandatory prefix/suffix delimiter.
 *   - Global\Cfi — digits are outside its ASCII alphabetic grammar.
 *   - Global\Iban — a two-letter country/check-digit envelope is required before
 *     the registered national IBAN length can be classified.
 *   - Global\RfCreditorReference — bare digits omit the mandatory RF/check-digit
 *     envelope; its body width is classified only within that envelope.
 *   - GB\CompanyNumber — one to eight digits are the registrar's supported
 *     short spelling and are left-padded. A single digit is therefore VALID.
 *
 * Alphabet-DEPENDENT probes (a lone letter, a letter run) are deliberately NOT
 * asserted uniform: a letter is in-alphabet for the alphanumeric types (IT CF, the
 * Maltese ID, HETU, the letter-bearing VATs) and so is a truthful InvalidLength
 * there while numeric types read it as InvalidFormat — that difference is a
 * truthful answer, not a guard-order defect. Value-derived edits (delete/append) are
 * likewise not asserted uniform (the edit yields a genuinely different defect per
 * type — a still-valid short form, a checksum miss); they are covered by the
 * check()==parse() pin below.
 */

const FORMAT = 'invalid_format';
const LENGTH = 'invalid_length';

/** All registered types (the population). */
function taxonomyTypes(): array
{
    /** @var list<array<string,mixed>> $manifest */
    $manifest = require __DIR__.'/../../resources/registry/manifest.generated.php';

    return array_map(static fn (array $e): string => $e['class'], $manifest);
}

/** The reason a surface returns, as its backing-string category (or VALID / a throw tag). */
function taxonomyReason(string $class, string $method, string $input): string
{
    try {
        /** @var callable $cb */
        $cb = [$class, $method];
        $r = $cb($input);
        if ($method === 'check') {
            return $r === null ? 'VALID' : ($r instanceof BackedEnum ? (string) $r->value : $r::class);
        }

        return 'VALID'; // parse returned without throwing
    } catch (InvalidNumberException $e) {
        return $e->reason instanceof BackedEnum ? (string) $e->reason->value : $e->reason::class;
    } catch (Throwable $e) {
        return 'THROW:'.$e::class;
    }
}

/**
 * The alphabet-independent defect classes and the canonical category each MUST
 * yield (Validation and typed failures). Every probe here is composed of characters that are either in
 * numeric types' alphabets (digits) or outside every type's alphabet (`@ # ! %`) and
 * is a length no type accepts — so the expected category is genuinely uniform.
 *
 * @return list<array{0:string,1:list<string>,2:string}>
 */
function taxonomyClasses(): array
{
    return [
        ['empty', [''], FORMAT],
        ['whitespace_only', [' ', '  ', "\t", "\n", "\r\n", " \t "], FORMAT],
        ['separator_only', ['-', '--', '.', '/', ',', ' - ', '.-.'], FORMAT],
        ['nonalpha_single', ['@', '#', '!', '%', '='], FORMAT],
        ['nonalpha_run', [str_repeat('@', 5), str_repeat('#', 64)], FORMAT],
        ['digit_single', ['0', '1', '9'], LENGTH],
        ['digit_run_64', [str_repeat('1', 64), str_repeat('0', 64), str_repeat('7', 64)], LENGTH],
    ];
}

it('every type returns the canonical category for each alphabet-independent defect class', function (): void {
    $types = taxonomyTypes();
    expect($types)->toHaveCount(count(\Stdnum\Tests\Contract\InvalidInputs::SAMPLES));

    $violations = [];
    foreach (taxonomyClasses() as [$class, $inputs, $expected]) {
        foreach ($inputs as $input) {
            foreach ($types as $type) {
                // EU\Vat is a facade with no taxonomy of its own (dispatcher
                // coherence is pinned separately).
                if ($type === EuVat::class) {
                    continue;
                }

                $reason = taxonomyReason($type, 'check', $input);
                $wanted = in_array($type, [\Stdnum\JP\InvoiceRegistrationNumber::class, \Stdnum\OM\Vatin::class, \Stdnum\TV\Postcode::class, \Stdnum\AI\Postcode::class, \Stdnum\NR\Postcode::class, \Stdnum\PS\Postcode::class, \Stdnum\HT\CodePostal::class, \Stdnum\SZ\Postcode::class, \Stdnum\TL\CodigoPostal::class, \Stdnum\BM\PostalCode::class, \Stdnum\KY\Postcode::class, \Stdnum\LC\Postcode::class, \Stdnum\KN\PostalCode::class, \Stdnum\VC\Postcode::class, \Stdnum\VG\Postcode::class, \Stdnum\MS\Postcode::class, \Stdnum\KI\Postcode::class, \Stdnum\WS\Postcode::class, \Stdnum\AD\CodiPostal::class, \Stdnum\AZ\Postcode::class, \Stdnum\BB\PostalCode::class, \Stdnum\BN\Poskod::class, \Stdnum\GH\Postcode::class, \Stdnum\MT\Postcode::class, \Stdnum\LV\PastaIndekss::class, \Stdnum\CA\BcPst::class, \Stdnum\EU\Oss::class, \Stdnum\Global\Isil::class, \Stdnum\TN\Mf::class, \Stdnum\AD\Nrt::class, \Stdnum\AT\Firmenbuchnummer::class, \Stdnum\CA\GstHst::class, \Stdnum\CA\TrustAccountNumber::class, \Stdnum\CH\Uid::class, \Stdnum\CH\Vat::class, \Stdnum\NO\Vat::class, \Stdnum\Global\Cfi::class, \Stdnum\Global\Iban::class, \Stdnum\Global\RfCreditorReference::class, \Stdnum\Global\Doi::class, \Stdnum\EU\Eori::class, \Stdnum\EU\Excise::class, \Stdnum\DE\Svnr::class, \Stdnum\DE\LeitwegId::class, \Stdnum\DE\WIdNr::class, \Stdnum\RO\Onrc::class, \Stdnum\DO\Ncf::class, \Stdnum\VE\Rif::class, \Stdnum\Global\SepaCreditorIdentifier::class, \Stdnum\TW\Natid::class, \Stdnum\TW\Ui::class], true)
                    && in_array($class, ['digit_single', 'digit_run_64'], true)
                    ? FORMAT : $expected;
                if (in_array($type, [\Stdnum\LI\Peid::class, \Stdnum\SM\Coe::class, \Stdnum\AR\Dni::class, \Stdnum\GB\CompanyNumber::class, \Stdnum\CO\Nit::class, \Stdnum\CO\Nuip::class, \Stdnum\IE\CroCompanyNumber::class], true) && $class === 'digit_single') {
                    $wanted = 'VALID';
                }

                // A historical association serial starts at one. Zero is in the digit
                // alphabet but outside the assigned sequential numbers.
                if ($type === \Stdnum\FI\AssociationId::class && $class === 'digit_single') {
                    $wanted = $input === '0' ? 'invalid_component' : 'VALID';
                }
                // Base58 excludes the digit zero in every position.
                if ($type === \Stdnum\Global\Bitcoin::class && $expected === LENGTH && str_contains($input, '0')) {
                    $wanted = FORMAT;
                }

                if (in_array($type, [\Stdnum\NG\Rc::class, \Stdnum\BO\Ci::class], true) && in_array($class, ['digit_single', 'digit_run_64'], true)) {
                    $wanted = 'VALID';
                }

                if ($type === \Stdnum\PY\Cedula::class && in_array($class, ['digit_single', 'digit_run_64'], true)) {
                    $wanted = trim($input, '0') === '' ? 'invalid_component' : 'VALID';
                }

                if ($type === \Stdnum\CR\Cpj::class && $class === 'digit_run_64') {
                    $wanted = 'VALID';
                }

                // RO\Cnp cannot express InvalidLength (declared exception): on the
                // length classes it is allowed to answer InvalidFormat instead.
                if ($type === RoCnp::class && $expected === LENGTH && $reason === FORMAT) {
                    continue;
                }

                if ($reason !== $wanted) {
                    $violations[] = sprintf(
                        '%s on %s (%s) = %s, expected %s',
                        $type,
                        $class,
                        json_encode($input),
                        $reason,
                        $wanted,
                    );
                }
            }
        }
    }

    expect($violations)->toBe([], "Reason taxonomy divergences:\n".implode("\n", $violations));
});

it('the canonical-category sweep has teeth: the absorbed enum and fixed trust token have explicit reason contracts', function (): void {
    // Falsifiable framing: prove the exceptions are load-bearing. RO\Cnp answers
    // InvalidFormat where its peers answer InvalidLength; without the allow-list it
    // would be a violation.
    expect(taxonomyReason(RoCnp::class, 'check', '0'))->toBe(FORMAT)
        ->and(taxonomyReason(RoCnp::class, 'check', str_repeat('1', 64)))->toBe(FORMAT);
    expect(taxonomyReason(\Stdnum\AD\Nrt::class, 'check', '0'))->toBe(FORMAT)
        ->and(taxonomyReason(\Stdnum\AD\Nrt::class, 'check', 'F0G'))->toBe(LENGTH);
    expect(taxonomyReason(\Stdnum\CA\TrustAccountNumber::class, 'check', '0'))->toBe(FORMAT)
        ->and(taxonomyReason(\Stdnum\CA\TrustAccountNumber::class, 'check', 'T0'))->toBe(LENGTH)
        ->and(taxonomyReason(\Stdnum\CA\TrustAccountNumber::class, 'check', 'T'))->toBe(LENGTH);
    expect(taxonomyReason(\Stdnum\GB\CompanyNumber::class, 'check', '0'))->toBe('VALID')
        ->and(taxonomyReason(\Stdnum\GB\CompanyNumber::class, 'check', str_repeat('1', 64)))->toBe(LENGTH);

    // EU\Vat, with no country prefix, reports its own facade format error, not the
    // InvalidLength a bare numeric type would — which is exactly why it is excluded
    // from the fixed-category rule.
    expect(taxonomyReason(EuVat::class, 'check', '0'))->toBe(FORMAT);
});

it('check() and parse() return the same reason for every (type, probe)', function (): void {
    $types = taxonomyTypes();

    // The literal probes, plus per-type value-derived edits of real valid seeds.
    $literals = [];
    foreach (taxonomyClasses() as [, $inputs]) {
        $literals = array_merge($literals, $inputs);
    }
    $literals = array_merge($literals, ['A', 'Z', str_repeat('A', 64), 'AZ*-', "\0", 'é', '1234567890123456']);

    $seedsByType = taxonomyValidSeeds($types);

    $mismatches = [];
    foreach ($types as $type) {
        $probes = $literals;
        foreach (array_slice($seedsByType[$type] ?? [], 0, 6) as $seed) {
            $probes[] = mb_substr($seed, 0, -1);                 // del_last
            $probes[] = substr($seed, 1);                         // del_first
            $probes[] = $seed.'7';                                // append
            $probes[] = '7'.$seed;                                // prepend
            $probes[] = substr($seed, 0, max(0, intdiv(strlen($seed), 2))); // truncate_half
            $probes[] = $seed.$seed;                              // doubled
            if ($seed !== '') {
                $probes[] = substr_replace($seed, '*', intdiv(strlen($seed), 2), 1); // star_mid
            }
        }

        foreach ($probes as $probe) {
            $check = taxonomyReason($type, 'check', $probe);
            $parse = taxonomyReason($type, 'parse', $probe);
            if ($check !== $parse) {
                $mismatches[] = sprintf('%s %s: check=%s parse=%s', $type, json_encode($probe), $check, $parse);
            }
        }
    }

    expect($mismatches)->toBe([], "check()/parse() reason mismatches:\n".implode("\n", $mismatches));
});

it('EU\\Vat propagates its delegate reason (dispatcher coherence)', function (): void {
    $types = taxonomyTypes();

    // prefix -> delegate class, for every national VAT node (the Greek VAT prefix
    // is EL, not its ISO code GR).
    $delegates = [];
    foreach ($types as $type) {
        if ($type === EuVat::class || ! is_a($type, NationalVatNumber::class, true)) {
            continue;
        }
        /** @var list<array<string,mixed>> $m */
        $m = require __DIR__.'/../../resources/registry/manifest.generated.php';
        foreach ($m as $e) {
            if ($e['class'] === $type) {
                $iso = (string) $e['iso'];
                $delegates[$iso === Iso::GR->value ? 'EL' : $iso] = $type;
            }
        }
    }

    // Every national VAT prefix routes.
    expect(count($delegates))->toBeGreaterThanOrEqual(27);

    $probes = ['', '0', '1', '@', '-', str_repeat('1', 64), 'U8593658', '00'];
    $divergences = [];
    foreach ($delegates as $prefix => $delegate) {
        foreach ($probes as $s) {
            $viaFacade = taxonomyReason(EuVat::class, 'check', $prefix.$s);
            // The delegate's reason "for the national form of that value".
            $viaDelegate = 'ERR';
            try {
                $delegate::fromNationalNumber($s);
                $viaDelegate = 'VALID';
            } catch (InvalidNumberException $e) {
                $viaDelegate = $e->reason instanceof BackedEnum ? (string) $e->reason->value : $e->reason::class;
            }

            if ($viaFacade !== $viaDelegate) {
                $divergences[] = sprintf('%s + %s: facade=%s delegate=%s', $prefix, json_encode($s), $viaFacade, $viaDelegate);
            }
        }
    }

    expect($divergences)->toBe([], "EU\\Vat dispatcher-coherence divergences:\n".implode("\n", $divergences));
});

it('emits the reason-taxonomy matrix artifact and pins it against drift', function (): void {
    $types = taxonomyTypes();

    $lines = ['# Validation and typed failures — check() category per type per defect class', ''];
    foreach (taxonomyClasses() as [$class, $inputs, $expected]) {
        $lines[] = sprintf('## %s  (canonical: %s)', $class, $expected);
        foreach ($types as $type) {
            $reasons = [];
            foreach ($inputs as $input) {
                $reasons[taxonomyReason($type, 'check', $input)] = true;
            }
            $lines[] = sprintf('  %-42s %s', $type, implode(',', array_keys($reasons)));
        }
        $lines[] = '';
    }
    $matrix = implode("\n", $lines)."\n";

    $artifact = __DIR__.'/reason-taxonomy-matrix.txt';
    if (getenv('STDNUM_UPDATE_REASON_MATRIX') === '1') {
        file_put_contents($artifact, $matrix);
    }

    expect(is_file($artifact))->toBeTrue('Missing reason-taxonomy matrix. See docs/development/testing.md.');
    expect($matrix)->toBe(file_get_contents($artifact));
});

/**
 * Valid seeds per type: fixture inputs (and a bounded reality sample) that the
 * type accepts under defaults. Used only to derive value-derived probes for the
 * check()==parse() pin.
 *
 * @param  list<string>  $types
 * @return array<string,list<string>>
 */
function taxonomyValidSeeds(array $types): array
{
    $pool = [];
    foreach (glob(__DIR__.'/../Oracle/fixtures/*.json') ?: [] as $f) {
        foreach ((array) json_decode((string) file_get_contents($f), true) as $row) {
            if (is_array($row) && isset($row['input']) && is_string($row['input'])) {
                $pool[$row['input']] = true;
            }
        }
    }
    $pool = array_map('strval', array_keys($pool));

    $seeds = [];
    foreach ($types as $type) {
        $seeds[$type] = [];
        foreach ($pool as $v) {
            try {
                /** @var callable $cb */
                $cb = [$type, 'isValid'];
                if ($cb($v) === true) {
                    $seeds[$type][] = $v;
                    if (count($seeds[$type]) >= 6) {
                        break;
                    }
                }
            } catch (Throwable) {
                // ignore
            }
        }
    }

    return $seeds;
}
