<?php

// SPDX-License-Identifier: MIT

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration;

use Pest\Mutate\Mutation;
use RuntimeException;

/** Parent-only storage of exact native renders. The native children still open ordinary physical files. */
final class MutationRenderSpool
{
    private static string $root;
    private static string $source;
    private static string $sourceHash;
    private static ?string $baseHash = null;
    private static array $active = [];
    private static array $bodyIds = [];

    public static function configure(string $root, string $source, string $sourceHash): void
    {
        if (isset(self::$root) || realpath($root) !== $root || realpath($source) !== $source ||
            hash_file('sha256', $source) !== $sourceHash) {
            throw new RuntimeException('Unverified native render spool.');
        }
        self::$root = $root;
        self::$source = $source;
        self::$sourceHash = $sourceHash;
    }

    private static function writeNew(string $path, string $bytes): array
    {
        $fp = fopen($path, 'xb');
        if ($fp === false || fwrite($fp, $bytes) !== strlen($bytes) || !fflush($fp)) {
            throw new RuntimeException('Native render spool write failed.');
        }
        $info = fstat($fp);
        fclose($fp);
        if (file_get_contents($path) !== $bytes || $info['nlink'] !== 1) {
            throw new RuntimeException('Native render spool physical readback failed.');
        }
        return [$info['dev'], $info['ino'], hash('sha256', $bytes)];
    }

    public static function capture(
        string $source,
        string $id,
        string $mutator,
        int $start,
        int $end,
        string $base,
        string $body,
        string $diff
    ): string {
        $key = hash('xxh3', $body);
        if ($source !== self::$source || hash_file('sha256', $source) !== self::$sourceHash ||
            $id !== hash('xxh3', $source.$mutator.$body) || isset(self::$bodyIds[$key]) ||
            $diff === '' || $start < 1 || $end < $start || $body === $base || max(strlen($body), strlen($base)) > 4194304) {
            throw new RuntimeException('Unexpected or ambiguous native render.');
        }
        $baseHash = hash('sha256', $base);
        if (self::$baseHash === null) {
            self::writeNew(self::$root.'/base', $base);
            self::$baseHash = $baseHash;
        } elseif (self::$baseHash !== $baseHash) {
            throw new RuntimeException('Native pretty-print base changed.');
        }
        $left = strspn($base ^ $body, "\0");
        $right = min(min(strlen($base), strlen($body)) - $left, strspn(strrev($base) ^ strrev($body), "\0"));
        $edit = substr($body, $left, strlen($body) - $left - $right);
        $meta = [$id, $source, $mutator, self::$sourceHash, hash('sha256', $body), $start, $end,
            $key, $baseHash, hash('sha256', $diff), $left, strlen($base) - $left - $right, strlen($edit)];
        self::writeNew(self::$root.'/rows/'.$id, json_encode($meta, JSON_THROW_ON_ERROR)."\n".$edit);
        self::$bodyIds[$key] = $id;
        return self::$root.'/active/'.$key;
    }

    private static function body(Mutation $m): string
    {
        $raw = file_get_contents(self::$root.'/rows/'.$m->id);
        [$header, $edit] = explode("\n", $raw, 2);
        $meta = json_decode($header, true, flags: JSON_THROW_ON_ERROR);
        [$id,$path,$mut,$orig,$render,$start,$end,$key,$baseHash,$diff,$left,$removed,$added] = $meta;
        $base = file_get_contents(self::$root.'/base');
        if ($m->id !== $id || $path !== self::$source || $mut !== $m->mutator || $orig !== self::$sourceHash ||
            $start !== $m->startLine || $end !== $m->endLine || $diff !== hash('sha256', $m->diff) ||
            $baseHash !== self::$baseHash || hash('sha256', $base) !== $baseHash ||
            !is_int($left) || !is_int($removed) || !is_int($added) || min($left, $added, $removed) < 0 ||
            $left + $removed > strlen($base) || strlen($edit) !== $added || strlen($base) - $removed + $added > 4194304) {
            throw new RuntimeException('Malformed native render recipe.');
        }
        $body = substr($base, 0, $left).$edit.substr($base, $left + $removed);
        if (hash('sha256', $body) !== $render || hash('xxh3', $body) !== $key ||
            hash('xxh3', $path.$mut.$body) !== $id || $m->modifiedSourcePath !== self::$root.'/active/'.$key) {
            throw new RuntimeException('Native expanded body differs.');
        }
        return $body;
    }

    public static function acquire(Mutation $m, bool $worker): void
    {
        if (isset(self::$active[$m->id])) {
            throw new RuntimeException('Native render is already leased.');
        }
        $body = self::body($m);
        $files = [$m->modifiedSourcePath => self::writeNew($m->modifiedSourcePath, $body)];
        if ($worker) {
            $mirror = dirname(self::$root).'/observations/sources/'.hash('sha256', $body).'.php';
            $files[$mirror] = self::writeNew($mirror, $body);
        }
        self::$active[$m->id] = $files;
    }

    public static function release(Mutation $m, bool $worker): void
    {
        $files = self::$active[$m->id] ?? [];
        if (count($files) !== ($worker ? 2 : 1)) {
            throw new RuntimeException('Native render release without its own lease.');
        }
        foreach ($files as $path => [$dev, $ino, $sha]) {
            clearstatcache(true, $path);
            $s = lstat($path);
            if ($s === false || ($s['mode'] & 0170000) !== 0100000 || $s['nlink'] !== 1 ||
                $s['uid'] !== posix_geteuid() || [$s['dev'],$s['ino']] !== [$dev,$ino] || hash_file('sha256', $path) !== $sha) {
                throw new RuntimeException('Substituted native render lease.');
            }
        }
        if ($worker) {
            $record = dirname(self::$root).'/observations/'.$m->id.'/record.json';
            $bytes = file_get_contents($record);
            $data = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
            if ($data['id'] !== $m->id || $data['state'] !== 'finished' || !$data['applied_readback'] ||
                $data['modified_sha256'] !== $files[$m->modifiedSourcePath][2] ||
                $data['original_sha256'] !== hash_file('sha256', self::$source) ||
                $data['diff'] !== $m->diff || $data['modified_source_path'] !== $m->modifiedSourcePath) {
                throw new RuntimeException('Native observer completion differs from physical material.');
            }
            self::writeNew(self::$root.'/released/'.$m->id, json_encode(
                ['record' => hash('sha256', $bytes), 'row' => hash_file('sha256', self::$root.'/rows/'.$m->id),
                 'files' => $files],
                JSON_THROW_ON_ERROR
            ));
        }
        foreach ($files as $path => $_) {
            if (!unlink($path)) {
                throw new RuntimeException('Native render lease could not be released.');
            }
        }
        unset(self::$active[$m->id]);
    }
}
