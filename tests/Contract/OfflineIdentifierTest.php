<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\Registry;

it('keeps service-specific inputs off every registered identifier', function (): void {
    $exposed = [];
    foreach (Registry::all() as $entry) {
        foreach (['existenceCountryCode', 'existenceNationalNumber'] as $method) {
            if (method_exists($entry['class'], $method)) {
                $exposed[] = $entry['id'].'::'.$method;
            }
        }
    }

    expect($exposed)->toBe([]);
});

// Composer may have no autoload prefix for a forbidden type. Inspect source names directly.
it('keeps the library independent of HTTP clients and service caches', function (): void {
    $references = [];
    $source = new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/src', FilesystemIterator::SKIP_DOTS);
    foreach (new RecursiveIteratorIterator($source) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        foreach (PhpToken::tokenize((string) file_get_contents($file->getPathname()), TOKEN_PARSE) as $token) {
            if (!$token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                continue;
            }

            $name = strtolower(ltrim($token->text, '\\')).'\\';
            foreach (['psr\\http\\', 'psr\\simplecache\\', 'stdnum\\online\\'] as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    $references[] = $file->getFilename().':'.$token->line.' '.$token->text;
                }
            }
        }
    }

    expect($references)->toBe([]);
});
