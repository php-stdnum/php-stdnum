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
        throw new RuntimeException('ISNI native assertion: '.$label);
    }
};
$rows = json_decode((string) file_get_contents($root.'/tests/Oracle/fixtures/global-isni.json'), true, flags: JSON_THROW_ON_ERROR);
$assert(count($rows) === 360, 'complete source-adjudicated vector population');
foreach ($rows as $row) {
    $reason = Stdnum\Global\Isni::check($row['input']);
    $assert(($reason === null) === $row['valid'], 'source-adjudicated verdict');
    $assert($reason?->value === ($row['reason'] ?? null), 'source-adjudicated typed reason');
    $assert(Stdnum\Global\Isni::isValid($row['input']) === $row['valid'], 'boolean boundary');
    $number = Stdnum\Global\Isni::tryParse($row['input']);
    $assert(($number !== null) === $row['valid'], 'nullable parser boundary');
}
$oldArgs = ini_set('zend.exception_ignore_args', '0');
$oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
try {
    foreach (['1422458635730477', '1422 4586 3573 0477', 'private-isni-native-marker-719432'] as $input) {
        $caught = null;
        try {
            Stdnum\Global\Isni::parse($input);
        } catch (Stdnum\Global\InvalidIsniException $error) {
            $caught = $error;
        }
        $assert($caught instanceof Stdnum\Global\InvalidIsniException, 'safe native typed exception');
        $assert(! str_contains($caught->getMessage(), $input) && ! str_contains((string) $caught, $input), 'safe native message and printed trace');
        $assert($caught->value === Stdnum\Support\Redact::label($input) && $caught->getPrevious() === null, 'safe retained input and no unsafe cause');
        foreach ($caught->getTrace() as $frame) {
            if (str_starts_with($frame['class'] ?? '', 'Stdnum\\') && ($frame['args'] ?? []) !== []) {
                $assert($frame['args'][0] instanceof SensitiveParameterValue, 'raw validation trace arguments protected');
            }
        }
    }
} finally {
    ini_set('zend.exception_ignore_args', $oldArgs);
    ini_set('zend.exception_string_param_max_len', $oldLength);
}
$number = Stdnum\Global\Isni::parse('ISNI 1422 4586 3573 0476');
$assert($number->compact() === '1422458635730476', 'source canonical grouping');
$assert($number->format(Stdnum\Global\IsniFormat::Separated) === '1422 4586 3573 0476', 'source separated grouping');
$assert($number->format(Stdnum\Global\IsniFormat::Printed) === 'ISNI 1422 4586 3573 0476', 'source printed grouping');
$assert($number->format(Stdnum\Global\IsniFormat::Masked) === '1**************6', 'native privacy mask');
$assert((string) $number === '1422458635730476' && json_encode($number) === '"1422458635730476"', 'canonical core disclosure');
$assert(in_array('global.isni', array_column(Stdnum\Registry\Registry::all(), 'id'), true), 'registered type');
$presenter = new Stdnum\Integration\IdentifierPresenter();
$assert($presenter->present($number, 'masked') === '1**************6', 'selected HTTP mask');
$assert($presenter->present($number) === '1422458635730476' && $presenter->present($number, 'canonical') === '1422458635730476', 'canonical HTTP output');
$entry = Stdnum\Registry\Registry::resolve('global.isni');
$assert($entry['class'] === Stdnum\Global\Isni::class && $entry['iso'] === null && $entry['scheme'] === 'global', 'global Registry identity');
$assert($entry['kind'] === 'public_identity', 'public identity purpose');
$assert(array_diff(['global.isni', 'global.orcid'], array_column(Stdnum\Detection\Scope::kind(Stdnum\Kind::PublicIdentity)->resolve(), 'id')) === [], 'public identity scope');
$assert(array_column(Stdnum\Detection\Scope::kind(Stdnum\Kind::Recording)->resolve(), 'id') === ['global.isrc'], 'recording scope retained');
$assert(in_array('global.isni', array_column(Stdnum\Detection\Scope::global()->resolve(), 'id'), true), 'in global scope');
$quality = array_column((new Stdnum\Registry\FakerQualityGenerator())->build()['rows'], null, 'id')['global.isni'];
$assert($quality['formation_rules'] === [], 'no component-allocation rule manufactured');
$assert($quality['control_rules'][0]['evidence_grade'] === 'SOURCED', 'exact control source grade');
$assert($quality['quality_levels'] === ['CONTROL_CONSTRAINED'], 'construction quality dimensions');
$assert($quality['assignment'] === array_fill_keys(['issued', 'unissued', 'reserved', 'unique', 'fictional', 'holder_association', 'current_status'], false), 'no allocation promises');
$assert($quality['clock']['policy'] === 'IGNORED' && $quality['rng']['local_draws'] === '15', 'bounded draw and clock contract');
$assert(! in_array('global.isni', array_column(Stdnum\Registry\Registry::byKind(Stdnum\Kind::Person), 'id'), true), 'no person-kind inference');
$assert(! in_array('global.isni', array_column(Stdnum\Registry\Registry::byKind(Stdnum\Kind::Company), 'id'), true), 'no company-kind inference');
$assert(Stdnum\Registry\Registry::resolve('global.orcid')['class'] !== $entry['class'], 'distinct ORCID Registry identity');
foreach (['isPerson', 'isCompany', 'getGender', 'getBirthDate', 'getCountry', 'getNationality', 'getHolderType', 'isAssigned', 'isRegistered', 'getStatus', 'toOrcid', 'toIsrc', 'toIswc', 'toLei'] as $method) {
    $assert(! method_exists(Stdnum\Global\Isni::class, $method), 'opaque public identity with no holder or cross-registry conversion');
}
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'binary' => PHP_BINARY, 'root' => $root, 'checks' => $checks, 'vectors' => count($rows)], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
