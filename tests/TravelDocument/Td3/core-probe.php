<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Composer\InstalledVersions;
use Stdnum\TravelDocument\Td3;
use Stdnum\TravelDocument\Td3\DatePrecision;

/**
 * Standalone smoke probe against an explicit physical no-dev Composer consumer.
 * The Utopia specimen is ICAO Doc 9303, eighth edition, Part 4, Appendix B,
 * Figure B-1 (Amendment 2, 20 February 2026); no real holder data is used.
 *
 * @link https://www.icao.int/sites/default/files/publications/DocSeries/9303_p4_cons_en.pdf
 */
if (! isset($argv[1])) {
    throw new RuntimeException('An explicit installed no-dev consumer is required.');
}
$consumer = realpath($argv[1]);
if ($consumer === false || ! is_file($consumer.'/vendor/autoload.php')) {
    throw new RuntimeException('An explicit installed no-dev consumer is required.');
}
require $consumer.'/vendor/autoload.php';

$assert = static function (bool $condition): void {
    if (! $condition) {
        throw new RuntimeException('The standalone TD3 production contract failed.');
    }
};

$installed = InstalledVersions::getInstallPath('php-stdnum/php-stdnum');
$assert(is_string($installed) && ! is_link($installed));
$source = realpath($installed.'/src');
$assert($source !== false && $source === realpath($installed).'/src' && ! is_link($installed.'/src'));
$assert(realpath((new ReflectionClass(Td3::class))->getFileName()) === $source.'/TravelDocument/Td3.php');

$line1 = 'PPUTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<';
$line2 = 'L898902C36UTO7408122F3404159ZE184226B<<<<<16';
$mrz = Td3::parse($line1, $line2);
$assert($mrz->rawLines() === [$line1, $line2]);
$assert($mrz->getDocumentCode() === 'PP');
$assert($mrz->getIssuingAuthority() === 'UTO');
$assert($mrz->getNameField() === substr($line1, 5));
$assert($mrz->getDocumentNumber() === 'L898902C3');
$assert($mrz->getDocumentNumberField() === 'L898902C3');
$assert($mrz->getNationality() === 'UTO');
$assert($mrz->getSex() === 'F');
$assert($mrz->getOptionalData() === 'ZE184226B<<<<<');
$assert($mrz->getBirthDate()->value() === '740812');
$assert($mrz->getBirthDate()->precision() === DatePrecision::Complete);
$assert($mrz->getExpiryDate()->value() === '340415');
$assert($mrz->getExpiryDate()->precision() === DatePrecision::Complete);
$assert(Td3::check($line1, $line2) === null);
$assert(Td3::tryParse($line1, substr($line2, 0, 43).'7') === null);
$assert(json_encode($mrz, JSON_THROW_ON_ERROR) === '{}');
$assert(! $mrz instanceof Stringable);

ob_start();
var_dump($mrz);
$debug = ob_get_clean();
$export = var_export($mrz, true);
foreach ([$line1, $line2, 'ERIKSSON', 'L898902C3', 'ZE184226B'] as $sensitive) {
    $assert(! str_contains($debug, $sensitive) && ! str_contains($export, $sensitive));
}
try {
    serialize($mrz);
    throw new RuntimeException('TD3 native serialization must refuse disclosure.');
} catch (LogicException $exception) {
    $assert(! str_contains($exception->getMessage(), $line2));
}

$packages = InstalledVersions::getInstalledPackages();
sort($packages);
$assert($packages === ['php-stdnum/core-consumer', 'php-stdnum/php-stdnum']);
foreach (array_merge(get_declared_classes(), get_declared_interfaces()) as $class) {
    $assert(preg_match('/^(Illuminate|Symfony|Doctrine)\\\\/', $class) !== 1);
    $assert(preg_match('/^Stdnum\\\\(?:Laravel|Symfony|Doctrine)\\\\/', $class) !== 1);
}

echo json_encode([
    'passed' => true,
    'php' => PHP_VERSION,
    'php_binary' => PHP_BINARY,
    'td3_source' => realpath((new ReflectionClass(Td3::class))->getFileName()),
    'td3_sha256' => hash_file('sha256', $source.'/TravelDocument/Td3.php'),
    'production_packages' => $packages,
    'optional_framework_classes_loaded' => [],
    'sensitive_output' => 'redacted',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
