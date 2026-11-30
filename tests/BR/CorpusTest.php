<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BR\Cnpj;
use Stdnum\BR\Cpf;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays independently sourced Brazilian cases with observed oracle annotations', function (string $class, string $file, int $size): void {
    $path = __DIR__.'/../Oracle/fixtures/'.$file;
    expect(is_file($path))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load($path);
    expect($rows)->toHaveCount($size);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect($class::isValid($row['input']))->toBe($row['valid'])
            ->and($class::check($row['input']))->toBe($reason);
    }
})->with([
    'CPF' => [Cpf::class, 'br-cpf.json', 43],
    'CNPJ numeric and alphanumeric' => [Cnpj::class, 'br-cnpj.json', 147],
]);
