<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Dedicated FPM probe. The private pool fixes the only available package paths.
$mode = getenv('STDNUM_BENCH_MODE');
$host = match ($mode) {
    'provider' => 'provider',
    'iban-alt' => 'comparison',
    'control', 'direct', 'iban', 'registry', 'native' => 'core',
    default => throw new RuntimeException('Unknown benchmark request.'),
};
$start = hrtime(true);
if ($mode !== 'control') {
    require getenv('STDNUM_BENCH_HOST').'/'.$host.'/vendor/autoload.php';
}
$autoload = hrtime(true);
$ok = match ($mode) {
    'control' => true,
    'direct' => Stdnum\DE\Vat::isValid('648615263'),
    'iban' => Stdnum\Global\Iban::isValid('DE65648615268428731566'),
    'iban-alt' => verify_iban('DE65648615268428731566'),
    'registry' => Stdnum\Registry\Registry::resolve('de.vat')['class'] === Stdnum\DE\Vat::class,
    'native' => Stdnum\DE\Vat::fake(seed: 42)->compact() === '648615263',
    'provider' => (static function () {
        $faker = Faker\Factory::create('en_US');
        $faker->addProvider(new Stdnum\FakerPHP\IdentifierProvider());

        return $faker->format('stdnumIdentifier', ['de.vat', 42])->compact() === '648615263';
    })(),
};
$end = hrtime(true);
$status = opcache_get_status(false);
echo json_encode(['ok' => $ok, 'pid' => getmypid(), 'version' => PHP_VERSION, 'sapi' => PHP_SAPI,
    'opcache' => $status !== false && $status['opcache_enabled'], 'hits' => $status['opcache_statistics']['hits'] ?? 0,
    'load_ns' => $autoload - $start, 'work_ns' => $end - $autoload], JSON_THROW_ON_ERROR);
