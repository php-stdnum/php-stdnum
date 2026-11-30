<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Oracle;

use RuntimeException;

/**
 * Reads a committed JSON fixture corpus and yields `{input => expected verdict}`
 * cases for differential assertion against the port.
 *
 * The corpus is curated by hand: each row records this library's adjudicated
 * verdict, with a hand-written note on how the dev-only oracles (python-stdnum,
 * LGPL; stdnum-js, MIT — never vendored or shipped) compared. It is committed so that
 * day-to-day CI needs neither Python nor Node. On every divergence apply the
 * authority hierarchy:
 *
 *   published official example > multi-oracle agreement > single oracle > own implementation.
 *
 * When the oracles disagree, read the primary spec — do not fit to an oracle
 * (python-stdnum is provably fallible; see tests/Oracle/README.md).
 *
 * @phpstan-type Case array{input: string, valid: bool, reason: string|null}
 */
final class FixtureCorpusRunner
{
    /**
     * Load a corpus file: a JSON array of
     * `{"input": "...", "valid": true|false, "reason"?: "..."}` objects.
     *
     * @return list<Case>
     */
    public function load(string $corpusFile): array
    {
        if (! is_file($corpusFile)) {
            throw new RuntimeException(sprintf('Corpus file not found: %s', $corpusFile));
        }

        $raw = file_get_contents($corpusFile);
        if ($raw === false) {
            throw new RuntimeException(sprintf('Unable to read corpus file: %s', $corpusFile));
        }

        /** @var mixed $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException(sprintf('Corpus must be a JSON array: %s', $corpusFile));
        }

        $cases = [];
        foreach ($decoded as $row) {
            $cases[] = $this->normalize($row, $corpusFile);
        }

        return $cases;
    }

    /**
     * Discover every committed corpus file under a directory.
     *
     * @return list<string>
     */
    public function corpora(string $directory): array
    {
        $matches = glob(rtrim($directory, '/\\').'/*.json');

        return $matches === false ? [] : $matches;
    }

    /**
     * @return Case
     */
    private function normalize(mixed $row, string $corpusFile): array
    {
        if (
            ! is_array($row)
            || ! isset($row['input']) || ! is_string($row['input'])
            || ! isset($row['valid']) || ! is_bool($row['valid'])
        ) {
            throw new RuntimeException(sprintf(
                'Malformed corpus row in %s: each row needs a string "input" and a bool "valid".',
                $corpusFile,
            ));
        }

        $reason = isset($row['reason']) && is_string($row['reason']) ? $row['reason'] : null;

        return ['input' => $row['input'], 'valid' => $row['valid'], 'reason' => $reason];
    }
}
