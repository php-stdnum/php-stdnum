<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Standalone source-first structural check. No ORCID records or profiles queried.
use Stdnum\Contract\Corroboration;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\InvalidOrcidException;
use Stdnum\Global\Isni;
use Stdnum\Global\Orcid;
use Stdnum\Global\OrcidFormat;
use Stdnum\InputRejection;
use Stdnum\Kind;
use Stdnum\Registry\Registry;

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
        throw new RuntimeException('ORCID independent native check failed: '.$label);
    }
};
$paths = [];
foreach ([Orcid::class, OrcidFormat::class, Isni::class, Registry::class, Stdnum\Verification\ExistenceVerifiable::class] as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    $assert(is_string($path) && str_starts_with(realpath($path), realpath($root).'/src/'), 'own loaded source');
    $paths[$class] = $path;
}
$assert(interface_exists(Stdnum\Verification\ExistenceVerifiable::class), 'real existence capability interface');
$assert(! is_subclass_of(Orcid::class, Stdnum\Verification\ExistenceVerifiable::class), 'no existence capability');
$data = json_decode(file_get_contents($root.'/tests/Global/Orcid/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
$assert($data['schema_version'] === 1 && $data['registry_id'] === 'global.orcid' && $data['identity'] === 'Open Researcher and Contributor ID', 'exact source identity');
$assert($data['control_standard'] === 'ISO/IEC 7064:2003 MOD 11-2' && $data['comparison_standard'] === 'ISO 27729:2024 Annex A', 'exact control version');
$assert(array_values(array_map(count(...), array_intersect_key($data, array_flip(['official_examples', 'controls', 'residuals', 'positional', 'boundaries'])))) === [3, 11, 11, 150, 17], 'positive source population');
$weights = [10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2];
$assert($data['weights'] === $weights && $data['target_remainder'] === 1, 'independent weighting constants');
$valid = array_merge(array_column($data['official_examples'], 'value'), array_column($data['controls'], 'value'), $data['positional'], $data['boundaries']);
$forms = 0;
foreach ($valid as $raw) {
    $sum = $raw[15] === 'X' ? 10 : (int) $raw[15];
    foreach ($weights as $index => $weight) {
        $sum += (int) $raw[$index] * $weight;
    }
    $assert($sum % 11 === 1, 'independent complete weighted aggregate');
    $grouped = implode('-', str_split($raw, 4));
    $uri = 'https://orcid.org/'.$grouped;
    foreach ([$raw, $grouped, $uri, " \t\r\n\v\f".$uri."\f\v\n\r\t "] as $form) {
        $error = null;
        try {
            $number = Orcid::parse($form);
        } catch (InvalidOrcidException $caught) {
            $error = $caught;
        }
        $assert($error === null, 'source-qualified valid form must parse');
        $assert($number->compact() === $raw && $number->value() === $raw && $number->value === $raw, 'exact canonical string');
        $assert((string) $number === $raw && $number->jsonSerialize() === $raw && json_encode($number) === json_encode($raw), 'core scalar policy');
        $assert($number->format(OrcidFormat::Separated) === $grouped && $number->format(OrcidFormat::Uri) === $uri, 'grouped/URI output');
        $assert($number->format(OrcidFormat::Masked) === $raw[0].str_repeat('*', 14).$raw[15], 'native masking');
        $assert(Orcid::isValid($form) && Orcid::tryParse($form)?->compact() === $raw && Orcid::check($form) === null, 'all nonthrowing entry points');
        $forms++;
    }
}
$assert($forms === count($valid) * 4 && $forms > 700, 'complete positive parse population');
foreach ($data['controls'] as $row) {
    foreach (str_split('0123456789X') as $control) {
        $assert(Orcid::check($row['body'].$control) === ($control === $row['control'] ? null : GenericInvalidReason::InvalidChecksum), 'all eleven control alternatives');
    }
}
$raw = '000000000000001X';
$uri = 'https://orcid.org/0000-0000-0000-001X';
$assert(Orcid::parse(str_repeat(' ', 128 - strlen($uri)).$uri)->compact() === $raw, 'original128 URI accepted');
$assert(Orcid::check(str_repeat(' ', 129 - strlen($uri)).$uri) === InputRejection::TooLarge, 'original129 URI rejected');
foreach (['http://orcid.org/', 'https://ORCID.ORG/', 'https://orcid.org:443/', 'https://u@orcid.org/', 'https://sandbox.orcid.org/', 'https://evil.example/', 'https://doi.org/', 'https://isni.org/isni/'] as $prefix) {
    $assert(Orcid::check($prefix.'0000-0000-0000-001X') === GenericInvalidReason::InvalidFormat, 'strict production envelope');
}
foreach (['?', '#', '/', '%00'] as $suffix) {
    $assert(Orcid::check($uri.$suffix) === GenericInvalidReason::InvalidFormat, 'strict path suffix');
}
foreach (["\0".$raw, "\u{00A0}".$raw, '0000 0000 0000 001X', '0000−0000-0000-001X', 'https://orcid.org/0000-0000-0000-001x', 'https://orcid.org/%30' . '000-0000-0000-001X'] as $bad) {
    $assert(Orcid::check($bad) === GenericInvalidReason::InvalidFormat, 'ASCII and separator discipline');
}
foreach (range(0, 14) as $position) {
    $assert(Orcid::check(substr_replace('0000000218250097', 'X', $position, 1)) === GenericInvalidReason::InvalidFormat, 'terminal X only');
}
$assert(Orcid::parse('000000000000001x')->compact() === $raw && Orcid::parse('0000-0000-0000-001x')->compact() === $raw, 'bare final x tolerance');
$assert(Orcid::corroboration() === [Corroboration::Checksum], 'checksum corroboration only');
$number = Orcid::parse('0000000218250097');
$presenter = new Stdnum\Integration\IdentifierPresenter();
$assert($presenter->present($number, 'masked') === '0**************7', 'selected HTTP mask');
$assert($presenter->present($number) === '0000000218250097' && $presenter->present($number, 'canonical') === '0000000218250097', 'canonical HTTP output');
$assert($presenter->present($number, OrcidFormat::Uri) === 'https://orcid.org/0000-0002-1825-0097', 'HTTP URI disclosure explicit');
$assert(array_diff(['global.isni', 'global.orcid'], array_column(Registry::byKind(Kind::PublicIdentity), 'id')) === [], 'public identity selectors');
$detector = new Detector();
foreach ([Scope::global(), Scope::kind(Kind::PublicIdentity), Scope::everything()] as $scope) {
    $list = $detector->detect($raw, $scope);
    $matches = array_values(array_filter($list->all(), static fn ($candidate): bool => in_array($candidate->id, [Isni::class, Orcid::class], true)));
    $assert(array_column($matches, 'id') === [Isni::class, Orcid::class] && $list->best() === null, 'equal evidence structural ambiguity');
}
$assert(array_column($detector->detect($uri, Scope::global())->all(), 'id') === [Orcid::class], 'qualified URI distinction');
foreach (['toIsni', 'toUri', 'getResearcher', 'isAuthenticated', 'isAssigned', 'exists', 'getStatus', 'getBirthDate', 'getGender'] as $method) {
    $assert(! method_exists(Orcid::class, $method), 'no unsupported identity/status/conversion API');
}
$oldArgs = ini_set('zend.exception_ignore_args', '0');
$oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
$marker = 'orcid-independent-private-946721';
try {
    foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check'] as $method) {
        $assert(count((new ReflectionMethod(Orcid::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class)) === 1, 'input argument attribute');
        try {
            $method === '__construct' ? new Orcid([$marker]) : Orcid::$method([$marker]);
            throw new RuntimeException('Wrong input type was accepted.');
        } catch (TypeError $error) {
            $assert(! str_contains((string) $error, $marker), 'actual TypeError text');
            $seen = 0;
            foreach ($error->getTrace() as $frame) {
                if (($frame['class'] ?? '') === Orcid::class) {
                    $seen++;
                    $assert($frame['args'][0] instanceof SensitiveParameterValue, 'actual TypeError raw argument');
                }
            }
            $assert($seen > 0, 'positive native trace frame');
        }
    }
    foreach ([[Stdnum\Global\Internal\OrcidStructure::class, 'normalize'], [Stdnum\Global\Internal\IsniChecksum::class, 'checkDigit']] as [$class, $method]) {
        try {
            $class::$method([$marker]);
            throw new RuntimeException('Wrong helper input type was accepted.');
        } catch (TypeError $error) {
            $assert(! str_contains((string) $error, $marker), 'actual helper TypeError text');
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class));
            $assert(count($frames) === 1 && $frames[0]['args'][0] instanceof SensitiveParameterValue, 'actual helper raw TypeError argument');
        }
    }
    try {
        Orcid::parse('https://orcid.org/0000-0002-1825-0098');
        throw new RuntimeException('Wrong control accepted.');
    } catch (InvalidOrcidException $error) {
        $assert($error->reason === GenericInvalidReason::InvalidChecksum && $error->getPrevious() === null, 'safe typed exception');
        $assert(! str_contains((string) $error, '0000-0002-1825-0098') && ! str_contains((string) $error, '0000000218250098'), 'actual original and normalized exception trace');
    }
} finally {
    ini_set('zend.exception_ignore_args', $oldArgs);
    ini_set('zend.exception_string_param_max_len', $oldLength);
}
echo json_encode(['status' => 'PASS', 'php' => PHP_VERSION, 'root' => $root, 'checks' => $checks, 'structural_values' => count($valid), 'forms' => $forms, 'own_paths' => $paths], JSON_THROW_ON_ERROR)."\n";
