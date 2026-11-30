<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\InventoryDoc;
use Stdnum\Registry\ProvenanceDoc;

dataset('registry document generators', [InventoryDoc::class, ProvenanceDoc::class]);

function expectDocumentIoFailure(Closure $operation, string $reason, Closure $isExpectedDiagnostic): void
{
    $diagnostics = [];
    $reporting = error_reporting();
    $previous = set_error_handler(static function (int $level, string $message, string $file, int $line) use ($reporting, $isExpectedDiagnostic, &$diagnostics, &$previous): bool {
        if (error_reporting() !== $reporting && $isExpectedDiagnostic($level, $message)) {
            $diagnostics[] = $message;

            return true;
        }

        return $previous !== null && $previous($level, $message, $file, $line) !== false;
    });
    try {
        expect($operation)->toThrow(RuntimeException::class, $reason);
    } finally {
        restore_error_handler();
    }
    expect($diagnostics)->not->toBeEmpty('The failed I/O operation must exercise the expected suppressed diagnostic.');
}

it('replaces a stale block once and preserves the surrounding bytes', function (string $generatorClass): void {
    $generator = new $generatorClass();
    $before = "Introduction\n".$generator::BEGIN_MARKER;
    $after = $generator::END_MARKER."\nAppendix\n";
    $path = tempnam(sys_get_temp_dir(), 'stdnum-generated-block-');
    try {
        file_put_contents($path, $before."\nold contents\n".$after);
        expect($generator->inject($path))->toBeTrue();
        $updated = file_get_contents($path);
        $rendered = $generator->render();
        expect($updated === $before."\n\n".$rendered."\n\n".$after)->toBeTrue('Only the marked block should be regenerated.')
            ->and($generator->extractBlock($updated) === $rendered)->toBeTrue()
            ->and($generator->inject($path))->toBeFalse();
    } finally {
        unlink($path);
    }
})->with('registry document generators');

it('distinguishes a failed document read from missing markers', function (string $generatorClass): void {
    $path = sys_get_temp_dir().'/stdnum-missing-block-'.bin2hex(random_bytes(12));
    expectDocumentIoFailure(
        fn () => (new $generatorClass())->inject($path),
        'Cannot read',
        static function (int $level, string $message) use ($path): bool {
            // PHP 8.6 omits the filename from the stream warning.
            $message = str_replace("($path):", '():', $message);

            return $level === E_WARNING && (str_starts_with($message, 'file_get_contents(): Failed to open stream:')
                || str_starts_with($message, 'fopen(): Failed to open stream:'));
        },
    );
})->with('registry document generators');

it('reports a failed write when a readable document cannot be updated', function (string $generatorClass): void {
    $generator = new $generatorClass();
    $original = $generator::BEGIN_MARKER."\nstale\n".$generator::END_MARKER;
    $path = 'data://text/plain;base64,'.base64_encode($original);
    expect(file_get_contents($path))->toBe($original);
    expectDocumentIoFailure(
        fn () => $generator->inject($path),
        'could not be written',
        static fn (int $level, string $message): bool => $level === E_NOTICE && $message === 'file_put_contents(): Stream is not writable',
    );
    expect(file_get_contents($path))->toBe($original);
})->with('registry document generators');

it('refuses to read or replace a block with incomplete or reversed markers', function (string $generatorClass): void {
    $generator = new $generatorClass();
    $path = tempnam(sys_get_temp_dir(), 'stdnum-generated-block-');
    try {
        foreach (['', $generator::BEGIN_MARKER, $generator::END_MARKER, $generator::END_MARKER."\n".$generator::BEGIN_MARKER] as $input) {
            file_put_contents($path, $input);
            expect($generator->extractBlock($input))->toBeNull()
                ->and(fn () => $generator->inject($path))->toThrow(function (RuntimeException $error) use ($generator): void {
                    expect($error->getMessage())->toContain('markers not found', $generator::BEGIN_MARKER);
                })
                ->and(file_get_contents($path))->toBe($input);
        }
    } finally {
        unlink($path);
    }
})->with('registry document generators');
