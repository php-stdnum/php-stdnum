<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Emit own-loader observations for verify-independent.py; no Composer/autoload source sharing.

$root = realpath($argv[1]);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Stdnum\\')) {
        $path = $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
        if (is_file($path)) {
            require $path;
        }
    }
});
require_once $root.'/src/Support/functions.php';
require_once $root.'/src/RO/Cnp/Functions.php';

use Stdnum\GB\Utr;
use Stdnum\GB\UtrFormat;

$paths = [];
foreach ([Utr::class, Stdnum\Registry\Registry::class, Stdnum\Support\Fake::class, Stdnum\Support\Random::class] as $class) {
    $path = realpath((new ReflectionClass($class))->getFileName());
    if (!str_starts_with($path, $root.'/src/')) {
        throw new RuntimeException('Independent probe loaded another source tree.');
    }
    $paths[$class] = ['path' => $path, 'sha256' => hash_file('sha256', $path)];
}
$now = new DateTimeImmutable('2026-11-08 00:30:00+14:00');
$other = new DateTimeImmutable('1850-02-28 23:59:59-12:00');
$seeds = array_merge(range(0, 1999), [PHP_INT_MIN, -4294967296, -1, 2147483648, 4294967295, 4294967296, PHP_INT_MAX]);
$rows = [];
foreach ($seeds as $seed) {
    mt_srand(1447);
    $expectedNext = mt_rand();
    mt_srand(1447);
    $value = Utr::fake(seed: $seed, now: $now);
    $next = mt_rand();
    $rows[] = [$seed, $value->value(), Utr::fake($seed, $now)->value(), Utr::fake(seed: $seed, now: $other)->value(), Utr::fake(seed: $seed)->value(), Utr::check($value->value())?->name, Utr::parse($value->value())->compact(), $value->format(UtrFormat::Separated), $value->format(UtrFormat::Masked), $next, $expectedNext];
}
mt_srand(1447);
$unseededSeed = mt_rand(0, 0x7FFFFFFF);
$unseededNext = mt_rand();
mt_srand(1447);
$unseeded = Utr::fake(now:$now)->value();
$after = mt_rand();
$forms = ['2234567890','22345 67890','K2234567890','2234567890K','k2234567890','2234567890k',"\x20\x09\x0A\x0D\x0B\x0C2234567890\x20\x09\x0A\x0D\x0B\x0C",'K 22345 67890','22345 67890 K','2000000000','1000000006','9000000001','8000000007','7000000002','6000000008','5000000003','4000000009','3000000004','2000000013','1000000005','1955839661','3282497350'];
$grammar = [];
foreach ($forms as $value) {
    $object = Utr::tryParse($value);
    $grammar[] = [$value,$object?->value(),Utr::check($value)?->name];
}
$bad = ['','223456789','22345678900','0002234567890','2234567890000','K0002234567890','2234567890000K','GB2234567890','KK2234567890','K2234567890K','22345K67890','22345-67890',"22345\t67890",'２２３４５６７８９０','٢٢٣٤٥٦٧٨٩٠',"\0".'2234567890',"\xC2\xA0".'2234567890','0234567890','1234567890'];
$reasons = [];
foreach ($bad as $value) {
    $reasons[] = [$value,Utr::check($value)?->name,Utr::tryParse($value)?->value()];
}
$exception = [];
foreach ([' K 12345 67890 ',str_repeat(' ', 119).'2234567890'] as $value) {
    try {
        Utr::parse($value);
        $exception[] = null;
    } catch (Stdnum\GB\InvalidUtrException$error) {
        $exception[] = [$value,$error->value,$error->reason->name,$error->getMessage()];
    }
}
$metadata = Stdnum\Registry\Registry::resolve('gb.utr');
echo json_encode(['version' => PHP_VERSION,'rows' => $rows,'unseeded' => [$unseededSeed,$unseeded,$after,$unseededNext],'grammar' => $grammar,'reasons' => $reasons,'exceptions' => $exception,'metadata' => $metadata,'paths' => $paths], JSON_THROW_ON_ERROR);
