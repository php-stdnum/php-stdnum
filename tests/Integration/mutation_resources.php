<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Composer's @php chooses the interpreter. Preserve it across the Python
// storage launcher, and pass every Pest argument without a shell or rewriting.
$arguments = array_slice($argv, 1);
$command = [
    'python3',
    __DIR__.'/mutation_resources.py',
    '--php',
    PHP_BINARY,
    ...($arguments === ['--help'] ? ['--help'] : ['--', ...$arguments]),
];
$process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, dirname(__DIR__, 2));
if (! is_resource($process)) {
    fwrite(STDERR, "Cannot start the managed mutation launcher.\n");
    exit(1);
}
$status = proc_close($process);
exit($status < 0 ? 1 : $status);
