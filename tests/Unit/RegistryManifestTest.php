<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AT\Vat as AustrianVat;
use Stdnum\AT\Vnr as AustrianVnr;
use Stdnum\BE\Bis as BelgianBis;
use Stdnum\BE\Rrn as BelgianRrn;
use Stdnum\BE\Vat as BelgianVat;
use Stdnum\BG\Egn as BulgarianEgn;
use Stdnum\BG\Vat as BulgarianVat;
use Stdnum\CY\Vat as CypriotVat;
use Stdnum\CZ\Rc as CzechRc;
use Stdnum\CZ\Vat as CzechVat;
use Stdnum\DE\IdNr as GermanIdNr;
use Stdnum\DE\Vat as GermanVat;
use Stdnum\DK\Cpr as DanishCpr;
use Stdnum\DK\Vat as DanishVat;
use Stdnum\EE\Isikukood as EstonianIsikukood;
use Stdnum\EE\Vat as EstonianVat;
use Stdnum\ES\Dni as SpanishDni;
use Stdnum\ES\Vat as SpanishVat;
use Stdnum\EU\Vat as EuVat;
use Stdnum\FI\Hetu as FinnishHetu;
use Stdnum\FI\Vat as FinnishVat;
use Stdnum\FR\Nir as FrenchNir;
use Stdnum\FR\Vat as FrenchVat;
use Stdnum\GR\Amka as GreekAmka;
use Stdnum\GR\Vat as GreekVat;
use Stdnum\HR\Vat as CroatianVat;
use Stdnum\HU\Adoazonosito as HungarianAdoazonosito;
use Stdnum\HU\Vat as HungarianVat;
use Stdnum\IE\Pps as IrishPps;
use Stdnum\IE\Vat as IrishVat;
use Stdnum\Iso;
use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\Kind;
use Stdnum\LT\AsmensKodas as LithuanianAsmensKodas;
use Stdnum\LT\Vat as LithuanianVat;
use Stdnum\LU\LegalMatricule as LuxembourgLegalMatricule;
use Stdnum\LU\Matricule as LuxembourgMatricule;
use Stdnum\LU\Vat as LuxembourgVat;
use Stdnum\LV\PersonasKods as LatvianPersonasKods;
use Stdnum\LV\Vat as LatvianVat;
use Stdnum\MT\IdentityCard as MalteseIdentityCard;
use Stdnum\MT\Vat as MalteseVat;
use Stdnum\NL\Bsn as DutchBsn;
use Stdnum\NL\Vat as DutchVat;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\PL\Vat as PolishVat;
use Stdnum\PT\Vat as PortugueseVat;
use Stdnum\Registry\ManifestGenerator;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Vat as RomanianVat;
use Stdnum\SE\Personnummer as SwedishPersonnummer;
use Stdnum\SE\Samordningsnummer as SwedishSamordningsnummer;
use Stdnum\SE\Vat as SwedishVat;
use Stdnum\SI\Emso as SlovenianEmso;
use Stdnum\SI\Vat as SlovenianVat;
use Stdnum\SK\Rc as SlovakRc;
use Stdnum\SK\Vat as SlovakVat;

$root = dirname(__DIR__, 2);

/**
 * The registry entry for a class, found by its stable identity (the FQCN) rather
 * than by its position in the ISO grouping. Keying the per-ISO pins by class
 * instead of `$xx[0]` / `$xx[2]` stops a re-sort of a country's numbers from
 * silently pinning the wrong type (a change once broke two positional pins in
 * exactly this way).
 *
 * @param  list<array<string, mixed>>  $entries
 * @return array<string, mixed>
 */
function registryEntryByClass(array $entries, string $class): array
{
    foreach ($entries as $entry) {
        if (($entry['class'] ?? null) === $class) {
            return $entry;
        }
    }

    throw new \RuntimeException(sprintf('no registry entry for %s', $class));
}

it('keeps the committed manifest in sync with the source attributes (no drift)', function () use ($root): void {
    $build = sys_get_temp_dir().'/stdnum-manifest-'.bin2hex(random_bytes(8));
    $directory = $build.'/registry';
    $path = $directory.'/manifest.php';
    $committedPath = $root.'/resources/registry/manifest.generated.php';
    $committed = require $committedPath;

    try {
        $count = (new ManifestGenerator())->write($root.'/src', $path);
        expect($count)->toBe(count($committed))
            ->and(is_file($path))->toBeTrue()
            ->and(file_get_contents($path) === file_get_contents($committedPath))->toBeTrue('Regeneration must reproduce the committed manifest bytes.')
            ->and((require $path) === $committed)->toBeTrue('The generated PHP must return the complete manifest.')
            ->and($committed === (new ManifestGenerator())->generate($root.'/src'))->toBeTrue('The manifest must hold every entry in its order.')
            ->and(preg_match('/^  \d+ =>/m', file_get_contents($path)))->toBe(0, 'A new type must change only its own lines.');
        if (PHP_OS_FAMILY !== 'Windows') {
            expect(fileperms($directory) & 0o111)->toBe(0o111 & ~umask(), 'The new directory must be searchable wherever the umask permits.');
        }
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
        if (is_dir($directory)) {
            rmdir($directory);
        }
        if (is_dir($build)) {
            rmdir($build);
        }
    }
});

it('reports the path when it cannot create or write a registry manifest', function (): void {
    $root = sys_get_temp_dir().'/stdnum-manifest-failure-'.bin2hex(random_bytes(8));
    mkdir($root);
    $blocker = $root.'/file';
    file_put_contents($blocker, 'keep');
    $generator = new ManifestGenerator();
    $previous = set_error_handler(static function (int $level, string $message, string $file, int $line) use ($root, &$previous): bool {
        $streamWarning = str_replace("($root):", '():', $message);
        if (str_starts_with($message, 'mkdir(') || str_starts_with($streamWarning, 'file_put_contents(): Failed to open stream:')
            || str_starts_with($streamWarning, 'fopen(): Failed to open stream:')) {
            return true;
        }

        return $previous !== null && $previous($level, $message, $file, $line) !== false;
    }, E_WARNING);
    try {
        expect(fn () => $generator->write($root, $blocker.'/nested/manifest.php'))->toThrow(function (RuntimeException $error) use ($blocker): void {
            expect($error->getMessage())->toContain('create manifest directory', $blocker.'/nested');
        });
        expect(fn () => $generator->write($root, $root))->toThrow(function (RuntimeException $error) use ($root): void {
            expect($error->getMessage())->toContain('write manifest', $root);
        })
            ->and(file_get_contents($blocker))->toBe('keep');
    } finally {
        restore_error_handler();
        unlink($blocker);
        rmdir($root);
    }
});

it('uses a directory that becomes available during a failed creation attempt', function (): void {
    $directory = tempnam(sys_get_temp_dir(), 'stdnum-manifest-race-');
    $path = $directory.'/manifest.php';
    // Model a second publisher making the directory available before the writer rechecks it.
    $previous = set_error_handler(static function (int $level, string $message, string $file, int $line) use ($directory, &$previous): bool {
        if (str_starts_with($message, 'mkdir(') && is_file($directory)) {
            unlink($directory);
            mkdir($directory);

            return true;
        }

        return $previous !== null && $previous($level, $message, $file, $line) !== false;
    }, E_WARNING);
    try {
        expect(fn () => (new ManifestGenerator())->write($directory.'/absent', $path))->not->toThrow(RuntimeException::class);
        expect(require $path)->toBe([]);
    } finally {
        restore_error_handler();
        if (is_file($path)) {
            unlink($path);
        }
        if (is_dir($directory)) {
            rmdir($directory);
        } elseif (is_file($directory)) {
            unlink($directory);
        }
    }
});

it('skips unloadable candidates and rejects conflicting number metadata', function (): void {
    $root = sys_get_temp_dir().'/stdnum-source-'.bin2hex(random_bytes(8));
    $directory = $root.'/ScanFixtures';
    mkdir($directory, 0o700, true);
    $generator = new ManifestGenerator();
    $namespace = '<?php namespace Stdnum\\ScanFixtures; ';
    $national = '\\Stdnum\\Attribute\\NumberType(\\Stdnum\\Iso::DE, \\Stdnum\\Kind::Tax, "Fixture")';
    $global = '\\Stdnum\\Attribute\\GlobalNumberType(\\Stdnum\\Kind::Tax, "Fixture")';
    $optional = $directory.'/OptionalType.php';
    $valid = $directory.'/ValidType.php';
    $conflict = $directory.'/ConflictingType.php';
    $manifest = $root.'/manifest.php';
    file_put_contents($optional, $namespace."#[$national] final class OptionalType extends MissingFrameworkAdapter {}");
    file_put_contents($valid, $namespace."#[$national] final class ValidType {}");
    file_put_contents($manifest, '<?php return [];');

    $loader = static function (string $class) use ($directory): void {
        if (str_starts_with($class, 'Stdnum\\ScanFixtures\\')) {
            $path = $directory.'/'.substr($class, strlen('Stdnum\\ScanFixtures\\')).'.php';
            if (is_file($path)) {
                require $path;
            }
        }
    };
    spl_autoload_register($loader, true, true);
    try {
        expect($generator->generate($root.'/absent'))->toBe([])
            ->and($generator->write($root, $manifest))->toBe(1)
            ->and(array_column(require $manifest, 'id'))->toBe(['de.valid_type']);

        file_put_contents($conflict, $namespace."#[$national, $global] final class ConflictingType {}");
        expect(fn () => $generator->generate($root))->toThrow(InvalidArgumentException::class);
    } finally {
        spl_autoload_unregister($loader);
        if (is_file($conflict)) {
            unlink($conflict);
        }
        unlink($manifest);
        unlink($valid);
        unlink($optional);
        rmdir($directory);
        rmdir($root);
    }
});

it('registers the RO CNP with its declared metadata', function (): void {
    Registry::flush();

    // Romanian entries are sorted by class name.
    $ro = Registry::byIso(Iso::RO);

    expect($ro)->toHaveCount(8)
        ->and(registryEntryByClass($ro, Cnp::class))->toBe([
            'class' => Cnp::class,
            'iso' => 'RO',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],   // Registry and detection: the tax administration uses the CNP as a TIN
            'name' => 'CNP',
            'localName' => 'Cod Numeric Personal',
            'abbreviation' => 'CNP',
            'id' => 'ro.cnp',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($ro, Cnp::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($ro, Cnp::class));
});

it('registers the RO VAT (CIF/CUI) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(RO) is [CNP, NIF, CIF]; the CIF is the third entry.
    $ro = Registry::byIso(Iso::RO);

    expect(registryEntryByClass($ro, RomanianVat::class))->toBe([
        'class' => RomanianVat::class,
        'iso' => 'RO',
        'kind' => 'vat',
        // Registry and detection: the authority marks person=T (a PFA's VAT code), so Person is IN
        // the maximal set — the set records what the identifier is ISSUED for, not
        // what a value proves. The residual (ro-vat-person-possibility) still records
        // that no offline discriminator exists, so a caller cannot read `person` off
        // a given CUI. Before Registry and detection RO/SK/HR withheld it while CZ/ES/GR/PL/PT/SI
        // declared it on identical authority verdicts.
        'kinds' => ['vat', 'person', 'tax'],
        'name' => 'Romanian VAT',
        'localName' => 'Cod de Identificare Fiscală',
        'abbreviation' => 'CIF',
        'id' => 'ro.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($ro, RomanianVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($ro, RomanianVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($ro, RomanianVat::class));
});

it('registers the PL PESEL with its declared metadata', function (): void {
    Registry::flush();

    $pl = Registry::byIso(Iso::PL);

    // The court register, passport, PESEL, REGON and VAT have separate entries.
    expect($pl)->toHaveCount(6)
        ->and(registryEntryByClass($pl, Pesel::class))->toBe([
            'class' => Pesel::class,
            'iso' => 'PL',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],   // Registry and detection: PESEL is the resident non-business tax identifier
            'name' => 'PESEL',
            'localName' => 'Powszechny Elektroniczny System Ewidencji Ludności',
            'abbreviation' => 'PESEL',
            'id' => 'pl.pesel',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($pl, Pesel::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($pl, Pesel::class));
});

it('registers the IT Codice Fiscale with its declared metadata', function (): void {
    Registry::flush();

    $it = Registry::byIso(Iso::IT);

    // Select the Codice Fiscale independently of the other Italian contracts.
    expect($it)->toHaveCount(5)
        ->and(registryEntryByClass($it, CodiceFiscale::class))->toBe([
            'class' => CodiceFiscale::class,
            'iso' => 'IT',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],   // Registry and detection: the natural-person CF is the Italian TIN
            'name' => 'Codice Fiscale',
            'localName' => 'Codice Fiscale',
            'abbreviation' => 'CF',
            'id' => 'it.codice_fiscale',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($it, CodiceFiscale::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($it, CodiceFiscale::class));
});

it('registers the IT Partita IVA under the Vat kind (first non-Person kind)', function (): void {
    Registry::flush();

    $it = Registry::byIso(Iso::IT);

    expect(registryEntryByClass($it, PartitaIva::class))->toBe([
        'class' => PartitaIva::class,
        'iso' => 'IT',
        'kind' => 'vat',
        'name' => 'Partita IVA',
        'localName' => 'Partita IVA',
        'abbreviation' => 'P.IVA',
        'id' => 'it.partita_iva',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($it, PartitaIva::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($it, PartitaIva::class));
});

it('registers the DE IdNr as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(DE) is [IdNr, Passport, VAT, WKN] (IdNr sorts first by class); the IdNr is the
    // personal tax number, so it is indexed under both Person and Tax.
    $de = Registry::byIso(Iso::DE);

    expect($de)->toHaveCount(10)
        ->and(registryEntryByClass($de, GermanIdNr::class))->toBe([
            'class' => GermanIdNr::class,
            'iso' => 'DE',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'Steuer-Identifikationsnummer',
            'localName' => 'Steuerliche Identifikationsnummer',
            'abbreviation' => 'IdNr',
            'id' => 'de.id_nr',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($de, GermanIdNr::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($de, GermanIdNr::class));
});

it('registers the DE VAT under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(DE) is [IdNr, Passport, VAT, WKN]; the VAT is the second entry.
    $de = Registry::byIso(Iso::DE);

    expect(registryEntryByClass($de, GermanVat::class))->toBe([
        'class' => GermanVat::class,
        'iso' => 'DE',
        'kind' => 'vat',
        'kinds' => ['vat', 'company'],
        'name' => 'German VAT',
        'localName' => 'Umsatzsteuer-Identifikationsnummer',
        'abbreviation' => 'USt-IdNr.',
        'id' => 'de.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($de, GermanVat::class));
});

it('registers the EU VAT dispatcher under the EU jurisdiction and the Vat kind', function (): void {
    Registry::flush();

    $eu = Registry::byIso(Iso::EU);

    expect($eu)->toHaveCount(8)
        ->and(registryEntryByClass($eu, EuVat::class))->toBe([
            'class' => EuVat::class,
            'iso' => 'EU',
            'kind' => 'vat',
            'name' => 'EU VAT',
            'localName' => 'VAT identification number',
            'abbreviation' => 'VAT',
            'id' => 'eu.vat',
        ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($eu, EuVat::class));
});

it('registers the PL VAT (NIP) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(PL) is [PESEL, NIP]; the NIP is the second (VAT) entry.
    $pl = Registry::byIso(Iso::PL);

    expect(registryEntryByClass($pl, PolishVat::class))->toBe([
        'class' => PolishVat::class,
        'iso' => 'PL',
        'kind' => 'vat',
        // Registry and detection: the NIP is the tax id (tax=T fact) and is issued to natural
        // persons too (person=T). No offline discriminator, so Person is in the
        // MAXIMAL set as a declared-residual possibility (pl-vat-person-possibility).
        'kinds' => ['vat', 'company', 'person', 'tax'],
        'name' => 'Polish VAT',
        'localName' => 'Numer Identyfikacji Podatkowej',
        'abbreviation' => 'NIP',
        'id' => 'pl.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($pl, PolishVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($pl, PolishVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($pl, PolishVat::class));
});

it('registers the NL BSN as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(NL) is [BSN, Passport, VAT] (BSN sorts first by class); the BSN is the tax
    // number, so it is indexed under both Person and Tax.
    $nl = Registry::byIso(Iso::NL);

    expect($nl)->toHaveCount(8)
        ->and(registryEntryByClass($nl, DutchBsn::class))->toBe([
            'class' => DutchBsn::class,
            'iso' => 'NL',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'BSN',
            'localName' => 'Burgerservicenummer',
            'abbreviation' => 'BSN',
            'id' => 'nl.bsn',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($nl, DutchBsn::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($nl, DutchBsn::class));
});

it('registers the NL VAT (btw-id) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(NL) is [BSN, VAT]; the VAT is the second entry.
    $nl = Registry::byIso(Iso::NL);

    expect(registryEntryByClass($nl, DutchVat::class))->toBe([
        'class' => DutchVat::class,
        'iso' => 'NL',
        'kind' => 'vat',
        'name' => 'Dutch VAT',
        'localName' => 'btw-identificatienummer',
        'abbreviation' => 'btw-id',
        'id' => 'nl.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($nl, DutchVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($nl, DutchVat::class));
});

it('registers the FR NIR as a Person-only number (the French tax number is separate)', function (): void {
    Registry::flush();

    // byIso(FR) is [NIR, SIREN, SIRET, VAT] (NIR sorts first by class). The NIR is Person only —
    // no Tax facet, unlike the ES/NL/BE/SE personal IDs.
    $fr = Registry::byIso(Iso::FR);

    expect($fr)->toHaveCount(7)
        ->and(registryEntryByClass($fr, FrenchNir::class))->toBe([
            'class' => FrenchNir::class,
            'iso' => 'FR',
            'kind' => 'person',
            'name' => 'NIR',
            'localName' => "Numéro d'inscription au répertoire (n° de sécurité sociale)",
            'abbreviation' => 'NIR',
            'id' => 'fr.nir',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($fr, FrenchNir::class))
        ->and(Registry::byKind(Kind::Tax))->not->toContain(registryEntryByClass($fr, FrenchNir::class));
});

it('registers the FR VAT (n° TVA) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(FR) retains the VAT alongside NIR, SIREN and SIRET.
    $fr = Registry::byIso(Iso::FR);

    expect(registryEntryByClass($fr, FrenchVat::class))->toBe([
        'class' => FrenchVat::class,
        'iso' => 'FR',
        'kind' => 'vat',
        'kinds' => ['vat', 'company'],
        'name' => 'French VAT',
        'localName' => 'numéro de TVA intracommunautaire',
        'abbreviation' => 'n° TVA',
        'id' => 'fr.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($fr, FrenchVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($fr, FrenchVat::class));
});

it('registers the ES DNI/NIE as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(ES) is [DNI, VAT] (DNI sorts first by class); the DNI/NIE is the
    // personal ID and, being the NIF, is indexed under both Person and Tax.
    $es = Registry::byIso(Iso::ES);

    expect($es)->toHaveCount(9)
        ->and(registryEntryByClass($es, SpanishDni::class))->toBe([
            'class' => SpanishDni::class,
            'iso' => 'ES',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'DNI / NIE',
            'localName' => 'Documento Nacional de Identidad / Número de Identidad de Extranjero',
            'abbreviation' => 'DNI',
            'id' => 'es.dni',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($es, SpanishDni::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($es, SpanishDni::class));
});

it('registers the ES VAT (NIF) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(ES) is [DNI, VAT]; the VAT is the second entry.
    $es = Registry::byIso(Iso::ES);

    expect(registryEntryByClass($es, SpanishVat::class))->toBe([
        'class' => SpanishVat::class,
        'iso' => 'ES',
        'kind' => 'vat',
        // Registry and detection: the NIF is also the fiscal number. Registry and detection adds Person to the
        // MAXIMAL set -- the family covers natural persons (DNI/NIE/K/L/M) as well
        // as companies -- and BranchFaceted narrows it per value, so a CIF is never
        // reported as a person.
        'kinds' => ['vat', 'company', 'person', 'tax'],
        'name' => 'Spanish VAT',
        'localName' => 'Número de Identificación Fiscal',
        'abbreviation' => 'NIF',
        'id' => 'es.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($es, SpanishVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($es, SpanishVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($es, SpanishVat::class));
});

it('registers the BE BIS number as a Person-only number, distinct from the RRN', function (): void {
    Registry::flush();

    // byIso(BE) is [BIS, OGM/VCS, Passport, RRN, VAT] (sorted by class name); the BIS is the KSZ/BCSS
    // foreigner/non-resident identifier, Person only, disjoint from the RRN by its
    // +20/+40 month field (Validation and typed failures).
    $be = Registry::byIso(Iso::BE);

    expect($be)->toHaveCount(7)
        ->and($be[0])->toBe([
            'class' => BelgianBis::class,
            'iso' => 'BE',
            'kind' => 'person',
            'name' => 'BIS number',
            'localName' => 'BIS-nummer / Numéro BIS',
            'abbreviation' => 'BIS',
            'id' => 'be.bis',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain($be[0]);

    // The BIS stays out of Kind::Tax. The authority record is ambiguous (OECD names
    // the RRN as the Belgian TIN; an FPS Finance page mentions the bis number
    // alongside), so Registry and detection declines to add the facet (residual be-bis-tax-ambiguous).
    expect(Registry::byKind(Kind::Tax))->not->toContain($be[0]);
});

it('registers the BE Rijksregisternummer as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(BE) is [BIS, OGM/VCS, Passport, RRN, VAT] (sorted by class name); the RRN is the tax
    // number, so it is indexed under both Person and Tax.
    $be = Registry::byIso(Iso::BE);

    expect($be)->toHaveCount(7)
        ->and(registryEntryByClass($be, BelgianRrn::class))->toBe([
            'class' => BelgianRrn::class,
            'iso' => 'BE',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'Rijksregisternummer',
            'localName' => 'Rijksregisternummer / Numéro de registre national',
            'abbreviation' => 'RRN',
            'id' => 'be.rrn',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($be, BelgianRrn::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($be, BelgianRrn::class));
});

it('registers the BE VAT (BTW) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(BE) is [BIS, OGM/VCS, RRN, VAT]; the VAT is keyed by its class.
    $be = Registry::byIso(Iso::BE);

    expect(registryEntryByClass($be, BelgianVat::class))->toBe([
        'class' => BelgianVat::class,
        'iso' => 'BE',
        'kind' => 'vat',
        'kinds' => ['vat', 'company'],
        'name' => 'Belgian VAT',
        'localName' => 'ondernemingsnummer',
        'abbreviation' => 'BTW',
        'id' => 'be.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($be, BelgianVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($be, BelgianVat::class));
});

it('registers the SE personnummer as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(SE) is [Orgnr, Personnummer, Samordningsnummer, VAT]; the
    // personnummer is the tax number, so it is indexed under both Person and Tax.
    $se = Registry::byIso(Iso::SE);

    expect($se)->toHaveCount(6)
        ->and(registryEntryByClass($se, SwedishPersonnummer::class))->toBe([
            'class' => SwedishPersonnummer::class,
            'iso' => 'SE',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'Personnummer',
            'localName' => 'personnummer',
            'abbreviation' => 'PIN',
            'id' => 'se.personnummer',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($se, SwedishPersonnummer::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($se, SwedishPersonnummer::class));
});

it('registers the SE samordningsnummer as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(SE) also includes Orgnr; the coordination number remains
    // a TIN for natural persons -> Person + Tax (SE samordningsnummer (coordination number)).
    $se = Registry::byIso(Iso::SE);

    expect(registryEntryByClass($se, SwedishSamordningsnummer::class))->toBe([
        'class' => SwedishSamordningsnummer::class,
        'iso' => 'SE',
        'kind' => 'person',
        'kinds' => ['person', 'tax'],
        'name' => 'Samordningsnummer',
        'localName' => 'samordningsnummer',
        'abbreviation' => 'coordination number',
        'id' => 'se.samordningsnummer',
    ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($se, SwedishSamordningsnummer::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($se, SwedishSamordningsnummer::class));
});

it('registers the SE VAT (Momsnr) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(SE) is [Personnummer, Samordningsnummer, VAT]; the VAT is keyed by its class.
    $se = Registry::byIso(Iso::SE);

    expect(registryEntryByClass($se, SwedishVat::class))->toBe([
        'class' => SwedishVat::class,
        'iso' => 'SE',
        'kind' => 'vat',
        'name' => 'Swedish VAT',
        'localName' => 'momsregistreringsnummer',
        'abbreviation' => 'Momsnr',
        'id' => 'se.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($se, SwedishVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($se, SwedishVat::class));
});

it('registers the AT VAT (UID) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(AT) is [VAT, Versicherungsnummer] — unusually the VAT sorts first,
    // Select the VAT by class independently of passport/insurance ordering.
    $at = Registry::byIso(Iso::AT);

    expect($at)->toHaveCount(6)
        ->and(registryEntryByClass($at, AustrianVat::class))->toBe([
            'class' => AustrianVat::class,
            'iso' => 'AT',
            'kind' => 'vat',
            'kinds' => ['vat', 'company'],
            'name' => 'Austrian VAT',
            'localName' => 'Umsatzsteuer-Identifikationsnummer',
            'abbreviation' => 'UID',
            'id' => 'at.vat',
        ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($at, AustrianVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($at, AustrianVat::class));
});

it('registers the AT Versicherungsnummer as a Person-only number (the Steuernummer/UID are separate)', function (): void {
    Registry::flush();

    // byIso(AT) is [VAT, Versicherungsnummer] (Vat sorts before Vnr); the SVNR is
    // the second entry. It is the social-security number only — Austria's tax
    // number is the Steuernummer and its VAT number is the UID — so it is Person
    // only, like the French NIR, Slovenian EMŠO and Greek AMKA.
    $at = Registry::byIso(Iso::AT);

    expect(registryEntryByClass($at, AustrianVnr::class))->toBe([
        'class' => AustrianVnr::class,
        'iso' => 'AT',
        'kind' => 'person',
        'name' => 'Versicherungsnummer',
        'localName' => 'Versicherungsnummer',
        'abbreviation' => 'SVNR',
        'id' => 'at.vnr',
    ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($at, AustrianVnr::class))
        ->and(Registry::byKind(Kind::Tax))->not->toContain(registryEntryByClass($at, AustrianVnr::class));
});

it('registers the DK CPR as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(DK) is [CPR, VAT] (CPR sorts first by class); the CPR is the personal
    // tax number, so it is indexed under both Person and Tax.
    $dk = Registry::byIso(Iso::DK);

    expect($dk)->toHaveCount(4)
        ->and(registryEntryByClass($dk, DanishCpr::class))->toBe([
            'class' => DanishCpr::class,
            'iso' => 'DK',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'CPR-nummer',
            'localName' => 'personnummer',
            'abbreviation' => 'CPR',
            'id' => 'dk.cpr',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($dk, DanishCpr::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($dk, DanishCpr::class));
});

it('registers the DK VAT (CVR) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(DK) is [CPR, VAT]; the VAT is the second entry.
    $dk = Registry::byIso(Iso::DK);

    expect(registryEntryByClass($dk, DanishVat::class))->toBe([
        'class' => DanishVat::class,
        'iso' => 'DK',
        'kind' => 'vat',
        // Skatteforvaltningen's Den juridiske vejledning 2026-2 makes a
        // Danish entity's VAT number its CVR/SE number, which is its tax number.
        'kinds' => ['vat', 'tax'],
        'name' => 'Danish VAT',
        'localName' => 'Momsregistreringsnummer',
        'abbreviation' => 'CVR',
        'id' => 'dk.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($dk, DanishVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($dk, DanishVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($dk, DanishVat::class));
});

it('registers the IE PPS as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(IE) is [Passport, PPS, VAT] (sorted by class); the PPS number is the
    // personal identifier and the individual tax reference, so it is indexed
    // under both Person and Tax.
    $ie = Registry::byIso(Iso::IE);

    expect($ie)->toHaveCount(5)
        ->and(registryEntryByClass($ie, IrishPps::class))->toBe([
            'class' => IrishPps::class,
            'iso' => 'IE',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'PPS number',
            'localName' => 'Personal Public Service Number',
            'abbreviation' => 'PPSN',
            'id' => 'ie.pps',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($ie, IrishPps::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($ie, IrishPps::class));
});

it('registers the IE VAT under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(IE) is [PPS, VAT]; the VAT is the second entry.
    $ie = Registry::byIso(Iso::IE);

    expect(registryEntryByClass($ie, IrishVat::class))->toBe([
        'class' => IrishVat::class,
        'iso' => 'IE',
        'kind' => 'vat',
        // TCA 1997 s. 885(1) makes an individual's VAT registration number
        // one of their tax reference numbers, so the type is issued to natural persons
        // and serves as a tax reference. A ninth letter H (a non-individual) drops
        // Person per value (BranchFaceted, Registry and detection).
        'kinds' => ['vat', 'tax', 'person'],
        'name' => 'Irish VAT',
        'localName' => 'Value Added Tax number',
        'abbreviation' => 'VAT',
        'id' => 'ie.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($ie, IrishVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($ie, IrishVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($ie, IrishVat::class));
});

it('registers the GR AMKA as a Person-only number (the AFM tax number is separate)', function (): void {
    Registry::flush();

    // byIso(GR) is [AMKA, VAT] (Amka sorts first by class); AMKA is the
    // social-security number only — Greece's tax number is the AFM (the VAT node)
    // — so it is Person only, like the French NIR.
    $gr = Registry::byIso(Iso::GR);

    expect($gr)->toHaveCount(4)
        ->and(registryEntryByClass($gr, GreekAmka::class))->toBe([
            'class' => GreekAmka::class,
            'iso' => 'GR',
            'kind' => 'person',
            'name' => 'AMKA',
            'localName' => 'Αριθμός Μητρώου Κοινωνικής Ασφάλισης',
            'abbreviation' => 'AMKA',
            'id' => 'gr.amka',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($gr, GreekAmka::class))
        ->and(Registry::byKind(Kind::Tax))->not->toContain(registryEntryByClass($gr, GreekAmka::class));
});

it('registers the GR VAT (ΑΦΜ) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(GR) is [AMKA, VAT]; the VAT is the second entry.
    $gr = Registry::byIso(Iso::GR);

    expect(registryEntryByClass($gr, GreekVat::class))->toBe([
        'class' => GreekVat::class,
        'iso' => 'GR',
        'kind' => 'vat',
        // Registry and detection: the ΑΦΜ is the tax number (tax=T fact) and is issued to natural
        // persons too (person=T). No offline discriminator, so Person is in the
        // MAXIMAL set as a declared-residual possibility (gr-vat-person-possibility).
        'kinds' => ['vat', 'company', 'person', 'tax'],
        'name' => 'Greek VAT',
        'localName' => 'Αριθμός Φορολογικού Μητρώου',
        'abbreviation' => 'ΑΦΜ',
        'id' => 'gr.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($gr, GreekVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($gr, GreekVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($gr, GreekVat::class));
});

it('registers the FI HETU as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(FI) is [HETU, VAT, Y-tunnus]; the HETU is the
    // personal tax number, so it is indexed under both Person and Tax.
    $fi = Registry::byIso(Iso::FI);

    expect($fi)->toHaveCount(7)
        ->and(registryEntryByClass($fi, FinnishHetu::class))->toBe([
            'class' => FinnishHetu::class,
            'iso' => 'FI',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'Henkilötunnus',
            'localName' => 'henkilötunnus',
            'abbreviation' => 'HETU',
            'id' => 'fi.hetu',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($fi, FinnishHetu::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($fi, FinnishHetu::class));
});

it('registers the FI VAT (ALV nro) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(FI) is [HETU, VAT, Y-tunnus]; VAT remains the second entry.
    $fi = Registry::byIso(Iso::FI);

    expect(registryEntryByClass($fi, FinnishVat::class))->toBe([
        'class' => FinnishVat::class,
        'iso' => 'FI',
        'kind' => 'vat',
        'kinds' => ['vat', 'company'],
        'name' => 'Finnish VAT',
        'localName' => 'Arvonlisäveronumero',
        'abbreviation' => 'ALV nro',
        'id' => 'fi.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($fi, FinnishVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($fi, FinnishVat::class));
});

it('registers the PT NIF as a tri-facet Vat + Person + Tax number', function (): void {
    Registry::flush();

    // The Portuguese NIF is the universal personal + tax + VAT number, so the
    // single PT\Vat class (still the EU-dispatcher VAT node) is multi-faceted:
    // Vat (primary) + Person + Tax. No new type; validation is unchanged.
    $pt = Registry::byIso(Iso::PT);

    expect($pt)->toHaveCount(4)
        ->and(registryEntryByClass($pt, PortugueseVat::class))->toBe([
            'class' => PortugueseVat::class,
            'iso' => 'PT',
            'kind' => 'vat',
            'kinds' => ['vat', 'company', 'person', 'tax'],
            'name' => 'Portuguese VAT',
            'localName' => 'Número de Identificação Fiscal',
            'abbreviation' => 'NIF',
            'id' => 'pt.vat',
        ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($pt, PortugueseVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($pt, PortugueseVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($pt, PortugueseVat::class));
});

it('registers the CZ rodné číslo as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // The Czech RČ is the personal tax number, so it is indexed under both
    // Person and Tax; select it independently of the country registry order.
    $cz = Registry::byIso(Iso::CZ);

    expect($cz)->toHaveCount(6)
        ->and(registryEntryByClass($cz, CzechRc::class))->toBe([
            'class' => CzechRc::class,
            'iso' => 'CZ',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'Rodné číslo',
            'localName' => 'rodné číslo',
            'abbreviation' => 'RČ',
            'id' => 'cz.rc',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($cz, CzechRc::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($cz, CzechRc::class));
});

it('registers the CZ VAT (DIČ) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // Select the Czech VAT by class independently of passport and RČ ordering.
    $cz = Registry::byIso(Iso::CZ);

    expect(registryEntryByClass($cz, CzechVat::class))->toBe([
        'class' => CzechVat::class,
        'iso' => 'CZ',
        'kind' => 'vat',
        // Registry and detection/Registry and detection: the DIČ is a VAT + tax number for all forms and — in its
        // RČ form — a natural person's (§130(3) daňového řádu; person=T, tax=T). The
        // holder class IS discriminable by length, so this is the MAXIMAL set and
        // BranchFaceted::kinds() reports the per-value subset (entity RČ-less forms
        // are {vat,tax}; the RČ form is {vat,tax,person}).
        'kinds' => ['vat', 'company', 'person', 'tax'],
        'name' => 'Czech VAT',
        'localName' => 'Daňové identifikační číslo',
        'abbreviation' => 'DIČ',
        'id' => 'cz.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($cz, CzechVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($cz, CzechVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($cz, CzechVat::class));
});

it('registers the HU adóazonosító jel as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(HU) is [adóazonosító, VAT] (Adoazonosito sorts first by class); the
    // adóazonosító jel is the natural-person tax identifier, so it is indexed
    // under both Person and Tax.
    $hu = Registry::byIso(Iso::HU);

    expect($hu)->toHaveCount(4)
        ->and(registryEntryByClass($hu, HungarianAdoazonosito::class))->toBe([
            'class' => HungarianAdoazonosito::class,
            'iso' => 'HU',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'Adóazonosító jel',
            'localName' => 'adóazonosító jel',
            'abbreviation' => 'adóazonosító',
            'id' => 'hu.adoazonosito',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($hu, HungarianAdoazonosito::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($hu, HungarianAdoazonosito::class));
});

it('registers the HU VAT (ANUM) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(HU) is [adóazonosító, VAT]; the VAT is the second entry.
    $hu = Registry::byIso(Iso::HU);

    expect(registryEntryByClass($hu, HungarianVat::class))->toBe([
        'class' => HungarianVat::class,
        'iso' => 'HU',
        'kind' => 'vat',
        // 2017. évi CL. törvény 7. § 2. counts the közösségi adószám among
        // the adóazonosító számok (tax identification numbers).
        'kinds' => ['vat', 'company', 'tax'],
        'name' => 'Hungarian VAT',
        'localName' => 'Közösségi adószám',
        'abbreviation' => 'ANUM',
        'id' => 'hu.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($hu, HungarianVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($hu, HungarianVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($hu, HungarianVat::class));
});

it('registers the SK rodné číslo as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // The Slovak RČ is the personal tax number, so it is indexed under both
    // Person and Tax; select it independently of the country registry order.
    $sk = Registry::byIso(Iso::SK);

    expect($sk)->toHaveCount(5)
        ->and(registryEntryByClass($sk, SlovakRc::class))->toBe([
            'class' => SlovakRc::class,
            'iso' => 'SK',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'Rodné číslo',
            'localName' => 'rodné číslo',
            'abbreviation' => 'RČ',
            'id' => 'sk.rc',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($sk, SlovakRc::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($sk, SlovakRc::class));
});

it('registers the SK VAT (IČ DPH) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // Select the Slovak VAT by class independently of passport and RČ ordering.
    $sk = Registry::byIso(Iso::SK);

    expect(registryEntryByClass($sk, SlovakVat::class))->toBe([
        'class' => SlovakVat::class,
        'iso' => 'SK',
        'kind' => 'vat',
        'kinds' => ['vat', 'company', 'person'],
        'name' => 'Slovak VAT',
        'localName' => 'Identifikačné číslo pre daň z pridanej hodnoty',
        'abbreviation' => 'IČ DPH',
        'id' => 'sk.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($sk, SlovakVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($sk, SlovakVat::class));
});

it('registers the SI EMŠO as a Person-only number (the tax number is separate)', function (): void {
    Registry::flush();

    // byIso(SI) is [EMŠO, VAT] (Emso sorts first by class); the EMŠO is the
    // citizen registry number only — Slovenia's tax number (davčna) is the
    // separate VAT node — so it is Person only, like the French NIR.
    $si = Registry::byIso(Iso::SI);

    expect($si)->toHaveCount(5)
        ->and(registryEntryByClass($si, SlovenianEmso::class))->toBe([
            'class' => SlovenianEmso::class,
            'iso' => 'SI',
            'kind' => 'person',
            'name' => 'EMŠO',
            'localName' => 'enotna matična številka občana',
            'abbreviation' => 'EMŠO',
            'id' => 'si.emso',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($si, SlovenianEmso::class))
        ->and(Registry::byKind(Kind::Tax))->not->toContain(registryEntryByClass($si, SlovenianEmso::class));
});

it('registers the SI VAT (ID za DDV) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(SI) is [EMŠO, VAT]; the VAT is the second entry.
    $si = Registry::byIso(Iso::SI);

    expect(registryEntryByClass($si, SlovenianVat::class))->toBe([
        'class' => SlovenianVat::class,
        'iso' => 'SI',
        'kind' => 'vat',
        // Registry and detection: the davčna is Slovenia's universal tax number (tax=T). Registry and detection:
        // FURS says it "defines the taxpayer (individuals and legal entities)"
        // (person=T) with no offline discriminator, so Person joins the maximal set
        // as a declared-residual possibility (si-vat-person-possibility).
        'kinds' => ['vat', 'company', 'person', 'tax'],
        'name' => 'Slovenian VAT',
        'localName' => 'Davčna številka',
        'abbreviation' => 'ID za DDV',
        'id' => 'si.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($si, SlovenianVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($si, SlovenianVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($si, SlovenianVat::class));
});

it('registers the HR OIB as a Vat + Tax + Person number (Registry and detection)', function (): void {
    Registry::flush();

    // The Croatian OIB is the VAT number and the tax number, so HR\Vat is Vat
    // (primary) + Tax. It is NOT class-wide Person: Zakon o OIB-u čl. 3-4 makes the
    // digits carry no holder information by statute, so reporting every OIB as a
    // person is a false positive. The person the authority also assigns is
    // recorded as a residual (hr-vat-person-possibility), not a class facet.
    $hr = Registry::byIso(Iso::HR);

    expect($hr)->toHaveCount(3)
        ->and(registryEntryByClass($hr, CroatianVat::class))->toBe([
            'class' => CroatianVat::class,
            'iso' => 'HR',
            'kind' => 'vat',
            'kinds' => ['vat', 'company', 'person', 'tax'],
            'name' => 'Croatian VAT',
            'localName' => 'Osobni identifikacijski broj',
            'abbreviation' => 'OIB',
            'id' => 'hr.vat',
        ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($hr, CroatianVat::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($hr, CroatianVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($hr, CroatianVat::class));
});

it('registers the BG ЕГН as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // The Bulgarian EGN is the identity/birth number and personal tax number,
    // so it is indexed under both Person and Tax. Select it by exact class.
    $bg = Registry::byIso(Iso::BG);

    expect($bg)->toHaveCount(5)
        ->and(registryEntryByClass($bg, BulgarianEgn::class))->toBe([
            'class' => BulgarianEgn::class,
            'iso' => 'BG',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'ЕГН',
            'localName' => 'единен граждански номер',
            'abbreviation' => 'ЕГН',
            'id' => 'bg.egn',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($bg, BulgarianEgn::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($bg, BulgarianEgn::class));
});

it('registers the BG VAT (ДДС номер) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // Select the Bulgarian VAT by class independently of EGN and passport ordering.
    $bg = Registry::byIso(Iso::BG);

    expect(registryEntryByClass($bg, BulgarianVat::class))->toBe([
        'class' => BulgarianVat::class,
        'iso' => 'BG',
        'kind' => 'vat',
        // ППЗДДС ДР § 1 т. 1 в), т. 4 — natural persons registered under the
        // ЗДДС hold a BG VAT number. Tax stays undeclared (the regulator's composition
        // is branch-sensitive; see BG VAT).
        'kinds' => ['vat', 'person'],
        'name' => 'Bulgarian VAT',
        'localName' => 'Идентификационен номер по ДДС',
        'abbreviation' => 'ДДС номер',
        'id' => 'bg.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($bg, BulgarianVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($bg, BulgarianVat::class))
        ->and(Registry::byKind(Kind::Tax))->not->toContain(registryEntryByClass($bg, BulgarianVat::class));
});

it('registers the EE isikukood as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(EE) is [Isikukood, VAT] (Isikukood sorts first by class); the
    // isikukood is the personal identification code and the individual tax
    // number, so it is indexed under both Person and Tax.
    $ee = Registry::byIso(Iso::EE);

    expect($ee)->toHaveCount(5)
        ->and(registryEntryByClass($ee, EstonianIsikukood::class))->toBe([
            'class' => EstonianIsikukood::class,
            'iso' => 'EE',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'Isikukood',
            'localName' => 'isikukood',
            'abbreviation' => 'IK',
            'id' => 'ee.isikukood',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($ee, EstonianIsikukood::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($ee, EstonianIsikukood::class));
});

it('registers the EE VAT (KMKR) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(EE) is [Isikukood, VAT]; the VAT is the second entry.
    $ee = Registry::byIso(Iso::EE);

    expect(registryEntryByClass($ee, EstonianVat::class))->toBe([
        'class' => EstonianVat::class,
        'iso' => 'EE',
        'kind' => 'vat',
        'name' => 'Estonian VAT',
        'localName' => 'Käibemaksukohustuslase number',
        'abbreviation' => 'KMKR',
        'id' => 'ee.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($ee, EstonianVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($ee, EstonianVat::class));
});

it('registers the MT identity card under its own ISO and the Person + Tax kinds', function (): void {
    Registry::flush();

    // For Maltese nationals the identity card number is the personal TIN and
    // is indexed under both Person and Tax.
    $mt = Registry::byIso(Iso::MT);

    expect($mt)->toHaveCount(4)
        ->and(registryEntryByClass($mt, MalteseIdentityCard::class))->toBe([
            'class' => MalteseIdentityCard::class,
            'iso' => 'MT',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'identity card number',
            'localName' => 'numru tal-karta tal-identità',
            'abbreviation' => 'ID',
            'id' => 'mt.identity_card',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($mt, MalteseIdentityCard::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($mt, MalteseIdentityCard::class));
});

it('registers the MT VAT under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    $mt = Registry::byIso(Iso::MT);

    expect(registryEntryByClass($mt, MalteseVat::class))->toBe([
        'class' => MalteseVat::class,
        'iso' => 'MT',
        'kind' => 'vat',
        'name' => 'Maltese VAT',
        'localName' => 'VAT number',
        'abbreviation' => 'VAT',
        'id' => 'mt.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($mt, MalteseVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($mt, MalteseVat::class));
});

it('registers the CY VAT (ΦΠΑ) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    $cy = Registry::byIso(Iso::CY);

    expect($cy)->toHaveCount(3)
        ->and(registryEntryByClass($cy, CypriotVat::class))->toBe([
            'class' => CypriotVat::class,
            'iso' => 'CY',
            'kind' => 'vat',
            // Registry and detection: NO Tax — the Cyprus VAT register is separate from the Tax
            // register (authority tax=F), so the earlier Tax over-claim is removed.
            // Person stays in the maximal set and BranchFaceted withholds it from the
            // leading digits the EU TIN sheet says an individual never carries; where
            // reported it is a possibility (cy-vat-person-possibility), not a fact.
            'kinds' => ['vat', 'person'],
            'name' => 'Cypriot VAT',
            'localName' => 'Αριθμός Εγγραφής Φ.Π.Α.',
            'abbreviation' => 'ΦΠΑ',
            'id' => 'cy.vat',
        ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($cy, CypriotVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($cy, CypriotVat::class))
        ->and(Registry::byKind(Kind::Tax))->not->toContain(registryEntryByClass($cy, CypriotVat::class));
});

it('registers the LV personas kods under its own ISO and the Person + Tax kinds', function (): void {
    Registry::flush();

    // byIso(LV) is [personas kods, VAT] (PersonasKods sorts first by class); the
    // personas kods is the individual TIN, so it is indexed under Person and Tax.
    $lv = Registry::byIso(Iso::LV);

    expect($lv)->toHaveCount(4)
        ->and(registryEntryByClass($lv, LatvianPersonasKods::class))->toBe([
            'class' => LatvianPersonasKods::class,
            'iso' => 'LV',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'personas kods',
            'localName' => 'personas kods',
            'abbreviation' => 'PK',
            'id' => 'lv.personas_kods',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($lv, LatvianPersonasKods::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($lv, LatvianPersonasKods::class));
});

it('registers the LV VAT (PVN) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(LV) is [personas kods, VAT]; the VAT is the second entry.
    $lv = Registry::byIso(Iso::LV);

    expect(registryEntryByClass($lv, LatvianVat::class))->toBe([
        'class' => LatvianVat::class,
        'iso' => 'LV',
        'kind' => 'vat',
        // PVN likums art. 56(1) registers natural persons in the VAT payers
        // register. Tax stays undeclared ("LV" + the taxpayer code is stated only in a
        // non-binding VID answer; see LV VAT).
        'kinds' => ['vat', 'person'],
        'name' => 'Latvian VAT',
        'localName' => 'Pievienotās vērtības nodoklis',
        'abbreviation' => 'PVN',
        'id' => 'lv.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($lv, LatvianVat::class))
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($lv, LatvianVat::class))
        ->and(Registry::byKind(Kind::Tax))->not->toContain(registryEntryByClass($lv, LatvianVat::class));
});

it('registers the LT asmens kodas as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    // byIso(LT) is [AsmensKodas, Passport, VAT] (AsmensKodas sorts first by class); the
    // asmens kodas is the personal identification code and the individual tax
    // number, so it is indexed under both Person and Tax.
    $lt = Registry::byIso(Iso::LT);

    expect($lt)->toHaveCount(4)
        ->and(registryEntryByClass($lt, LithuanianAsmensKodas::class))->toBe([
            'class' => LithuanianAsmensKodas::class,
            'iso' => 'LT',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'Asmens kodas',
            'localName' => 'asmens kodas',
            'abbreviation' => 'AK',
            'id' => 'lt.asmens_kodas',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($lt, LithuanianAsmensKodas::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($lt, LithuanianAsmensKodas::class));
});

it('registers the LT VAT (PVM) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(LT) is [AsmensKodas, Passport, VAT]; the VAT is the second entry.
    $lt = Registry::byIso(Iso::LT);

    expect(registryEntryByClass($lt, LithuanianVat::class))->toBe([
        'class' => LithuanianVat::class,
        'iso' => 'LT',
        'kind' => 'vat',
        'name' => 'Lithuanian VAT',
        'localName' => 'PVM mokėtojo kodas',
        'abbreviation' => 'PVM',
        'id' => 'lt.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($lt, LithuanianVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($lt, LithuanianVat::class));
});

it('registers the LU matricule under its own ISO and the Person + Tax kinds', function (): void {
    Registry::flush();

    // byIso(LU) is [LegalMatricule, matricule, VAT] (sorted by class); the
    // natural-person matricule is the national identifier and the individual tax
    // reference, so it is indexed under both Person and Tax.
    $lu = Registry::byIso(Iso::LU);

    expect($lu)->toHaveCount(5)
        ->and(registryEntryByClass($lu, LuxembourgMatricule::class))->toBe([
            'class' => LuxembourgMatricule::class,
            'iso' => 'LU',
            'kind' => 'person',
            'kinds' => ['person', 'tax'],
            'name' => 'matricule',
            'localName' => 'numéro d\'identification national',
            'abbreviation' => 'matricule',
            'id' => 'lu.matricule',
        ])
        ->and(Registry::byKind(Kind::Person))->toContain(registryEntryByClass($lu, LuxembourgMatricule::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($lu, LuxembourgMatricule::class));
});

it('registers the LU legal-person matricule as a Company + Tax number', function (): void {
    Registry::flush();

    // byIso(LU) is [LegalMatricule, matricule, VAT]; the legal-person matricule is
    // the company NIF -> Company + Tax (LU legal-person matricule (11-digit company NIF)), and it is Company's first member.
    $lu = Registry::byIso(Iso::LU);

    expect(registryEntryByClass($lu, LuxembourgLegalMatricule::class))->toBe([
        'class' => LuxembourgLegalMatricule::class,
        'iso' => 'LU',
        'kind' => 'company',
        'kinds' => ['company', 'tax'],
        'name' => 'legal-person matricule',
        'localName' => 'matricule d\'une personne morale',
        'abbreviation' => 'matricule',
        'id' => 'lu.legal_matricule',
    ])
        ->and(Registry::byKind(Kind::Company))->toContain(registryEntryByClass($lu, LuxembourgLegalMatricule::class))
        ->and(Registry::byKind(Kind::Tax))->toContain(registryEntryByClass($lu, LuxembourgLegalMatricule::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($lu, LuxembourgLegalMatricule::class));
});

it('registers the LU VAT (n° TVA) under its own ISO and the Vat kind', function (): void {
    Registry::flush();

    // byIso(LU) is [LegalMatricule, matricule, VAT]; the VAT is keyed by its class.
    $lu = Registry::byIso(Iso::LU);

    expect(registryEntryByClass($lu, LuxembourgVat::class))->toBe([
        'class' => LuxembourgVat::class,
        'iso' => 'LU',
        'kind' => 'vat',
        'name' => 'Luxembourg VAT',
        'localName' => 'Numéro d\'identification à la taxe sur la valeur ajoutée',
        'abbreviation' => 'TVA',
        'id' => 'lu.vat',
    ])
        ->and(Registry::byKind(Kind::Vat))->toContain(registryEntryByClass($lu, LuxembourgVat::class))
        ->and(Registry::byKind(Kind::Person))->not->toContain(registryEntryByClass($lu, LuxembourgVat::class));
});

it('indexes every landed number type across its kind facets', function (): void {
    Registry::flush();

    // Element-identity gate (was four bare counts + a count of all()):
    // each facet must resolve to EXACTLY this set of registered classes, in
    // registry order. A count is blind to which types answer it — a 1-out-1-in
    // swap, or a new type once the count is bumped, slips straight through. The
    // frozen class lists below are the registry's own truth pinned as the spec:
    // adding, removing, reordering or swapping any type diverges from them and
    // fails here. Multi-facet types (a personal ID that is also the tax number,
    // Privacy and disclosure; the ES NIF / SI davčna Tax nodes, Registry and detection; the tri-facet PT NIF
    // and HR OIB) appear under each of their kinds.
    expect(array_column(Registry::byKind(Kind::Person), 'class'))->toBe([
        'Stdnum\AD\Nrt',
        'Stdnum\AD\Passport',
        'Stdnum\AE\EmiratesId',
        'Stdnum\AF\Passport',
        'Stdnum\AF\Tin',
        'Stdnum\AG\Passport',
        'Stdnum\AI\Tin',
        'Stdnum\AL\Nipt',
        'Stdnum\AL\Passport',
        'Stdnum\AM\Passport',
        'Stdnum\AM\Tin',
        'Stdnum\AO\Bi',
        'Stdnum\AO\Nif',
        'Stdnum\AO\Passport',
        'Stdnum\AR\Dni',
        'Stdnum\AR\Passport',
        'Stdnum\AT\Firmenbuchnummer',
        'Stdnum\AT\Passport',
        'Stdnum\AT\Tin',
        'Stdnum\AT\Vnr',
        'Stdnum\AU\Abn',
        'Stdnum\AU\Passport',
        'Stdnum\AU\Tfn',
        'Stdnum\AW\Persoonsnummer',
        'Stdnum\AZ\Fin',
        'Stdnum\AZ\Passport',
        'Stdnum\AZ\Voen',
        'Stdnum\BA\Jib',
        'Stdnum\BA\Jmbg',
        'Stdnum\BA\Passport',
        'Stdnum\BB\Tin',
        'Stdnum\BD\Nid',
        'Stdnum\BE\Bis',
        'Stdnum\BE\Passport',
        'Stdnum\BE\Rrn',
        'Stdnum\BG\Egn',
        'Stdnum\BG\Passport',
        'Stdnum\BG\Pnf',
        'Stdnum\BG\Vat',
        'Stdnum\BO\Ci',
        'Stdnum\BR\Cnpj',
        'Stdnum\BR\Cpf',
        'Stdnum\BR\Nis',
        'Stdnum\BR\Passport',
        'Stdnum\BS\Passport',
        'Stdnum\BY\Passport',
        'Stdnum\BY\Unp',
        'Stdnum\BZ\Passport',
        'Stdnum\BZ\Tin',
        'Stdnum\CA\BcPhn',
        'Stdnum\CA\Itn',
        'Stdnum\CA\Passport',
        'Stdnum\CA\Sin',
        'Stdnum\CA\Ttn',
        'Stdnum\CH\Ahv',
        'Stdnum\CH\Passport',
        'Stdnum\CI\Passport',
        'Stdnum\CK\Rmd',
        'Stdnum\CL\Passport',
        'Stdnum\CL\Rut',
        'Stdnum\CN\Passport',
        'Stdnum\CN\Ric',
        'Stdnum\CO\Nit',
        'Stdnum\CO\Nuip',
        'Stdnum\CO\Passport',
        'Stdnum\CR\Cpf',
        'Stdnum\CR\Dimex',
        'Stdnum\CR\Passport',
        'Stdnum\CU\Ni',
        'Stdnum\CU\Passport',
        'Stdnum\CW\Crib',
        'Stdnum\CY\Passport',
        'Stdnum\CY\Vat',
        'Stdnum\CZ\Passport',
        'Stdnum\CZ\Rc',
        'Stdnum\CZ\Vat',
        'Stdnum\DE\IdNr',
        'Stdnum\DE\Passport',
        'Stdnum\DE\Svnr',
        'Stdnum\DK\Cpr',
        'Stdnum\DK\Passport',
        'Stdnum\DM\Passport',
        'Stdnum\DO\Cedula',
        'Stdnum\DO\Passport',
        'Stdnum\DO\Rnc',
        'Stdnum\DZ\Nif',
        'Stdnum\DZ\Passport',
        'Stdnum\EC\Ci',
        'Stdnum\EC\Passport',
        'Stdnum\EC\Ruc',
        'Stdnum\EE\Isikukood',
        'Stdnum\EE\Passport',
        'Stdnum\EG\NationalId',
        'Stdnum\EG\Passport',
        'Stdnum\EG\Tn',
        'Stdnum\ES\Dni',
        'Stdnum\ES\Nss',
        'Stdnum\ES\Passport',
        'Stdnum\ES\Vat',
        'Stdnum\ET\Fin',
        'Stdnum\FI\Hetu',
        'Stdnum\FI\Passport',
        'Stdnum\FI\Veronumero',
        'Stdnum\FJ\Passport',
        'Stdnum\FJ\Tin',
        'Stdnum\FO\Vn',
        'Stdnum\FR\Nif',
        'Stdnum\FR\Nir',
        'Stdnum\FR\Passport',
        'Stdnum\GB\Nhs',
        'Stdnum\GB\Nino',
        'Stdnum\GB\Passport',
        'Stdnum\GB\Upn',
        'Stdnum\GD\Passport',
        'Stdnum\GD\Tin',
        'Stdnum\GE\Nid',
        'Stdnum\GE\Passport',
        'Stdnum\GH\Passport',
        'Stdnum\GN\Nifp',
        'Stdnum\GR\Amka',
        'Stdnum\GR\Passport',
        'Stdnum\GR\Vat',
        'Stdnum\GT\Cui',
        'Stdnum\GT\Nit',
        'Stdnum\GT\Passport',
        'Stdnum\GY\Passport',
        'Stdnum\HK\Hkid',
        'Stdnum\HR\Passport',
        'Stdnum\HR\Vat',
        'Stdnum\HT\Passport',
        'Stdnum\HU\Adoazonosito',
        'Stdnum\HU\Passport',
        'Stdnum\ID\Nik',
        'Stdnum\IE\Passport',
        'Stdnum\IE\Pps',
        'Stdnum\IE\Vat',
        'Stdnum\IL\Idnr',
        'Stdnum\IN\Aadhaar',
        'Stdnum\IN\Din',
        'Stdnum\IN\Epic',
        'Stdnum\IN\Gstin',
        'Stdnum\IN\Pan',
        'Stdnum\IN\Passport',
        'Stdnum\IR\Passport',
        'Stdnum\IS\Kennitala',
        'Stdnum\IS\Vsk',
        'Stdnum\IT\CodiceFiscale\CodiceFiscale',
        'Stdnum\IT\Passport',
        'Stdnum\JM\Passport',
        'Stdnum\JM\Trn',
        'Stdnum\JP\IndividualNumber',
        'Stdnum\JP\InvoiceRegistrationNumber',
        'Stdnum\JP\Passport',
        'Stdnum\KE\Pin',
        'Stdnum\KH\Passport',
        'Stdnum\KR\Brn',
        'Stdnum\KR\Passport',
        'Stdnum\KR\Rrn',
        'Stdnum\KZ\Passport',
        'Stdnum\LA\Passport',
        'Stdnum\LB\Passport',
        'Stdnum\LI\Passport',
        'Stdnum\LI\Peid',
        'Stdnum\LK\Nic',
        'Stdnum\LK\Passport',
        'Stdnum\LT\AsmensKodas',
        'Stdnum\LT\Passport',
        'Stdnum\LU\Matricule',
        'Stdnum\LU\Passport',
        'Stdnum\LV\Passport',
        'Stdnum\LV\PersonasKods',
        'Stdnum\LV\Vat',
        'Stdnum\MA\Ice',
        'Stdnum\MD\Passport',
        'Stdnum\ME\Jmbg',
        'Stdnum\ME\Passport',
        'Stdnum\ME\Pib',
        'Stdnum\MK\Edb',
        'Stdnum\MK\Jmbg',
        'Stdnum\MT\IdentityCard',
        'Stdnum\MT\Passport',
        'Stdnum\MU\Nid',
        'Stdnum\MX\Curp',
        'Stdnum\MX\Passport',
        'Stdnum\MX\Rfc',
        'Stdnum\MY\Nric',
        'Stdnum\MY\Passport',
        'Stdnum\MZ\Bi',
        'Stdnum\MZ\Nuit',
        'Stdnum\NG\JtbTin',
        'Stdnum\NG\Nin',
        'Stdnum\NG\Passport',
        'Stdnum\NG\TaxId',
        'Stdnum\NL\Bsn',
        'Stdnum\NL\Onderwijsnummer',
        'Stdnum\NL\Passport',
        'Stdnum\NO\DNummer',
        'Stdnum\NO\Fodselsnummer',
        'Stdnum\NO\Passport',
        'Stdnum\NP\Nid',
        'Stdnum\NZ\Ird',
        'Stdnum\NZ\Passport',
        'Stdnum\OM\Passport',
        'Stdnum\OM\Vatin',
        'Stdnum\PE\Cui',
        'Stdnum\PE\Passport',
        'Stdnum\PE\Ruc',
        'Stdnum\PH\Passport',
        'Stdnum\PH\Pcn',
        'Stdnum\PH\Tin',
        'Stdnum\PK\Cnic',
        'Stdnum\PK\Ntn',
        'Stdnum\PK\Passport',
        'Stdnum\PL\Passport',
        'Stdnum\PL\Pesel\Pesel',
        'Stdnum\PL\Vat',
        'Stdnum\PT\Passport',
        'Stdnum\PT\Vat',
        'Stdnum\PY\Cedula',
        'Stdnum\PY\Passport',
        'Stdnum\PY\Ruc',
        'Stdnum\QA\Passport',
        'Stdnum\RO\Cnp\Cnp',
        'Stdnum\RO\Nif',
        'Stdnum\RO\Onrc',
        'Stdnum\RO\Passport',
        'Stdnum\RO\Vat',
        'Stdnum\RS\Jmbg',
        'Stdnum\RS\Passport',
        'Stdnum\RS\Pib',
        'Stdnum\RU\Inn',
        'Stdnum\RU\Passport',
        'Stdnum\SA\NationalId',
        'Stdnum\SA\Passport',
        'Stdnum\SC\Tin',
        'Stdnum\SE\Passport',
        'Stdnum\SE\Personnummer',
        'Stdnum\SE\Samordningsnummer',
        'Stdnum\SG\Fin',
        'Stdnum\SG\Nric',
        'Stdnum\SG\Passport',
        'Stdnum\SI\Emso',
        'Stdnum\SI\Passport',
        'Stdnum\SI\Vat',
        'Stdnum\SK\Ico',
        'Stdnum\SK\Passport',
        'Stdnum\SK\Rc',
        'Stdnum\SK\Vat',
        'Stdnum\SM\Coe',
        'Stdnum\SM\Passport',
        'Stdnum\SN\Passport',
        'Stdnum\SV\Nit',
        'Stdnum\SV\Passport',
        'Stdnum\TH\Passport',
        'Stdnum\TH\Pin',
        'Stdnum\TJ\Passport',
        'Stdnum\TN\Mf',
        'Stdnum\TN\Passport',
        'Stdnum\TR\Passport',
        'Stdnum\TR\TcKimlik',
        'Stdnum\TR\Vkn',
        'Stdnum\TT\Bir',
        'Stdnum\TT\Passport',
        'Stdnum\TW\Natid',
        'Stdnum\TW\Passport',
        'Stdnum\TW\TaxCode',
        'Stdnum\TW\Ui',
        'Stdnum\TZ\Nin',
        'Stdnum\TZ\Passport',
        'Stdnum\UA\Passport',
        'Stdnum\UA\Rntrc',
        'Stdnum\UG\Passport',
        'Stdnum\US\Atin',
        'Stdnum\US\Cage',
        'Stdnum\US\Ein',
        'Stdnum\US\Itin',
        'Stdnum\US\Mbi',
        'Stdnum\US\Npi',
        'Stdnum\US\Passport',
        'Stdnum\US\Ptin',
        'Stdnum\US\Ssn',
        'Stdnum\US\Uei',
        'Stdnum\UY\Cedula',
        'Stdnum\UY\Nie',
        'Stdnum\UY\Passport',
        'Stdnum\UY\Rut',
        'Stdnum\UZ\Passport',
        'Stdnum\VE\Passport',
        'Stdnum\VE\Rif',
        'Stdnum\VN\Mst',
        'Stdnum\VN\Passport',
        'Stdnum\WS\Passport',
        'Stdnum\XK\Passport',
        'Stdnum\YE\Passport',
        'Stdnum\ZA\Idnr',
        'Stdnum\ZA\Passport',
        'Stdnum\ZA\Tin',
        'Stdnum\ZM\Passport',
    ]);
});

it('indexes Brazilian identities under every declared purpose without adding a VAT identity', function (): void {
    expect(array_column(Registry::byIso(Iso::BR), 'class'))->toBe([
        'Stdnum\BR\Cep',
        'Stdnum\BR\Cnpj', 'Stdnum\BR\Cpf', 'Stdnum\BR\Nis', 'Stdnum\BR\Passport',
    ]);
    foreach ([
        [Kind::Person, ['Stdnum\BR\Cnpj', 'Stdnum\BR\Cpf', 'Stdnum\BR\Nis', 'Stdnum\BR\Passport']],
        [Kind::Company, ['Stdnum\BR\Cnpj']],
        [Kind::Tax, ['Stdnum\BR\Cnpj', 'Stdnum\BR\Cpf']],
        [Kind::Vat, []],
    ] as [$kind, $classes]) {
        $entries = array_values(array_filter(
            Registry::byKind($kind),
            static fn (array $entry): bool => $entry['iso'] === 'BR',
        ));
        expect(array_column($entries, 'class'))->toBe($classes);
    }
});
