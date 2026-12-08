<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Symfony\Component\Process\Process;

it('fails locally when the Belfiore checker cannot use cURL', function (): void {
    $checker = dirname(__DIR__, 2).'/bin/check-belfiore-freshness.php';
    $process = new Process([PHP_BINARY, '-d', 'disable_functions=curl_init', $checker]);

    expect($process->run())->toBe(4)
        ->and($process->getErrorOutput())->toContain('local failure', 'cURL');
});

it('reports an unreachable T4 endpoint as inconclusive', function (): void {
    $checker = dirname(__DIR__, 2).'/bin/check-belfiore-freshness.php';
    $process = new Process([PHP_BINARY, $checker], env: [
        'https_proxy' => 'http://127.0.0.1:1',
        'no_proxy' => '',
        'NO_PROXY' => '',
    ]);

    expect($process->run())->toBe(2)
        ->and($process->getErrorOutput())->toContain('T4 unavailable');
});

it('compares a T4 page only after reading every municipality row', function (string $rows, int $status, string $message): void {
    $checker = dirname(__DIR__, 2).'/bin/check-belfiore-freshness.php';
    $snapshot = "A001\tFIRST\nA002\tSECOND\n";
    $page = '<table><thead><tr><th>Codice Ente</th><th>Denominazione</th></tr></thead><tbody>'.$rows;
    $process = new Process([PHP_BINARY, '-r', <<<'CHECK'
        require $argv[1];
        exit(belfiore_check_freshness($argv[2], fn () => belfiore_t4_parse_letter('A', $argv[3])));
        CHECK, $checker, 'data://text/plain;base64,'.base64_encode($snapshot), $page]);

    expect($process->run())->toBe($status)
        ->and($process->getOutput().$process->getErrorOutput())->toContain($message);
})->with(function (): array {
    $first = '<tr><td class="text-center">A001</td><td>FIRST  </td></tr>';
    $second = '<tr><td>A002</td><td>SECOND</td></tr>';
    $end = '</tbody></table>';

    return [
        'current' => [$first.$second.$end, 0, 'current with Agenzia T4 (2 codes)'],
        'added' => [$first.$second.'<tr><td>A003</td><td>THIRD &amp; LAST</td></tr>'.$end, 1, '+A003 THIRD & LAST'],
        'removed' => [$second.$end, 1, '-A001 FIRST'],
        'renamed' => [$first.'<tr><td>A002</td><td>NEW NAME</td></tr>'.$end, 1, "~A002 'SECOND' -> 'NEW NAME'"],
        'truncated after a valid row' => [$first, 3, 'invalid T4 response'],
        'empty page' => [$end, 3, 'invalid T4 response'],
        'missing name after a valid row' => [$first.'<tr><td>A002</td></tr>'.$end, 3, 'invalid T4 response'],
        'wrong letter' => [$first.'<tr><td>B001</td><td>OTHER</td></tr>'.$end, 3, 'invalid T4 response'],
        'duplicate code' => [$first.'<tr><td>A001</td><td>OTHER</td></tr>'.$end, 3, 'invalid T4 response'],
    ];
});

it('distinguishes an invalid local Belfiore snapshot from upstream drift', function (): void {
    $checker = dirname(__DIR__, 2).'/bin/check-belfiore-freshness.php';
    $process = new Process([PHP_BINARY, '-r', <<<'CHECK'
        require $argv[1];
        exit(belfiore_check_freshness('data://text/plain,broken', fn () => ['A001' => 'FIRST']));
        CHECK, $checker]);

    expect($process->run())->toBe(4)
        ->and($process->getErrorOutput())->toContain('local failure');
});
