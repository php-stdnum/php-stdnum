<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Source-adjudicated vectors and observable privacy/metadata; no external packages.
$root = realpath($argv[1] ?? dirname(__DIR__, 3));
if ($root === false) {
    throw new RuntimeException('Missing native source tree.');
}
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\')) {
        require $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
    }
});
$checks = 0;
$assert = static function (bool $condition, string $label) use (&$checks): void {
    $checks++;
    if (! $condition) {
        throw new RuntimeException('ISWC native assertion: '.$label);
    }
};
$rows = json_decode((string) file_get_contents($root.'/tests/Oracle/fixtures/global-iswc.json'), true, flags: JSON_THROW_ON_ERROR);
$assert(count($rows) === 246, 'complete source-adjudicated vector population');
foreach ($rows as $row) {
    $reason = Stdnum\Global\Iswc::check($row['input']);
    $assert(($reason === null) === $row['valid'], 'source-adjudicated verdict');
    $assert($reason?->value === ($row['reason'] ?? null), 'source-adjudicated typed reason');
    $assert(Stdnum\Global\Iswc::isValid($row['input']) === $row['valid'], 'boolean boundary');
    $number = Stdnum\Global\Iswc::tryParse($row['input']);
    $assert(($number !== null) === $row['valid'], 'nullable parser boundary');
}
$number = Stdnum\Global\Iswc::parse('ISWC T-034.524.680-1');
$assert($number->compact() === 'T0345246801', 'source canonical grouping');
$assert($number->format(Stdnum\Global\IswcFormat::Separated) === 'T-034.524.680-1', 'source separated grouping');
$assert($number->format(Stdnum\Global\IswcFormat::Printed) === 'ISWC T-034.524.680-1', 'source printed grouping');
$assert($number->format(Stdnum\Global\IswcFormat::Masked) === 'T*********1', 'native privacy mask');
$assert((string) $number === 'T0345246801' && json_encode($number) === '"T0345246801"', 'canonical core disclosure');
$assert(in_array('global.iswc', array_column(Stdnum\Registry\Registry::all(), 'id'), true), 'registered type');
$presenter = new Stdnum\Integration\IdentifierPresenter();
$assert($presenter->present($number, 'masked') === 'T*********1', 'selected HTTP mask');
$assert($presenter->present($number) === 'T0345246801' && $presenter->present($number, 'canonical') === 'T0345246801', 'canonical HTTP output');
$entry = Stdnum\Registry\Registry::resolve('global.iswc');
$assert($entry['class'] === Stdnum\Global\Iswc::class && $entry['iso'] === null && $entry['scheme'] === 'global', 'global Registry identity');
$assert($entry['kind'] === 'musical_work', 'musical work purpose');
$assert(array_column(Stdnum\Detection\Scope::kind(Stdnum\Kind::MusicalWork)->resolve(), 'id') === ['global.iswc'], 'musical work scope');
$assert(array_column(Stdnum\Detection\Scope::kind(Stdnum\Kind::Recording)->resolve(), 'id') === ['global.isrc'], 'recording scope retained');
$assert(in_array('global.iswc', array_column(Stdnum\Detection\Scope::global()->resolve(), 'id'), true), 'in global scope');
$quality = array_column((new Stdnum\Registry\FakerQualityGenerator())->build()['rows'], null, 'id')['global.iswc'];
$assert($quality['formation_rules'][0]['evidence_grade'] === 'SOURCED', 'positive domain source grade');
$assert($quality['control_rules'][0]['evidence_grade'] === 'CORROBORATED', 'exact control source grade');
$assert($quality['quality_levels'] === ['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'], 'construction quality dimensions');
$assert($quality['assignment'] === array_fill_keys(['issued', 'unissued', 'reserved', 'unique', 'fictional', 'holder_association', 'current_status'], false), 'no allocation promises');
$assert($quality['clock']['policy'] === 'IGNORED' && $quality['rng']['local_draws'] === '1', 'bounded draw and clock contract');
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'binary' => PHP_BINARY, 'root' => $root, 'checks' => $checks, 'vectors' => count($rows)], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
