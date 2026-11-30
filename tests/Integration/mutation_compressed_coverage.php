<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration;

use UnexpectedValueException;

/** Read exactly one owned gzip member, preserving the stock report framing and payload. */
final class MutationCompressedCoverage
{
    public static function payload(string $path, string $header, string $footer): string
    {
        $fp = fopen($path, 'rb');
        if ($fp === false) {
            throw new UnexpectedValueException('Cannot open owned PCOV report.');
        }
        try {
            $st = fstat($fp);
            $limit = (int) getenv('STDNUM_VERIFY_MAX_WORK_BYTES');
            $memory = ini_parse_quantity(ini_get('memory_limit'));
            if ($path !== realpath($path) || realpath(dirname($path)) !== realpath(sys_get_temp_dir())
                || !preg_match('/\Aworker_\d+_stdout_[0-9a-f]+_coverage\z/D', basename($path))
                || ($st['mode'] & 0170000) !== 0100000 || $st['uid'] !== posix_geteuid() || $st['nlink'] !== 1
                || $limit <= 0 || $memory <= 0 || $st['size'] < 18 || $st['size'] > $limit
                || fread($fp, 3) !== "\x1f\x8b\x08" || fseek($fp, -8, SEEK_END) !== 0) {
                throw new UnexpectedValueException('Unexpected trial PCOV worker file.');
            }
            $trailer = fread($fp, 8);
            if ($trailer === false || strlen($trailer) !== 8 || fseek($fp, 0) !== 0) {
                throw new UnexpectedValueException('Missing PCOV member trailer.');
            }
            $meta = unpack('Vcrc/Vsize', $trailer);
            $size = $meta['size'];
            $payloadEnd = $size - strlen($footer);
            if ($payloadEnd <= strlen($header) || $size > $limit || $size > $memory - memory_get_usage(true)) {
                throw new UnexpectedValueException('Invalid expanded PCOV report size.');
            }
            $ctx = inflate_init(ZLIB_ENCODING_GZIP);
            $hash = hash_init('sha256');
            $crc = hash_init('crc32b');
            $compressedHash = hash_init('sha256');
            $decoded = $compressed = 0;
            $payload = $prefix = $suffix = '';
            while ($compressed < $st['size']) {
                $chunk = fread($fp, min(8192, $st['size'] - $compressed));
                if ($chunk === false || $chunk === '') {
                    throw new UnexpectedValueException('Unexpected end of compressed PCOV worker.');
                }
                $compressed += strlen($chunk);
                hash_update($compressedHash, $chunk);
                $out = inflate_add($ctx, $chunk, $compressed === $st['size'] ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
                if ($out === false || ($decoded + strlen($out)) > $size || inflate_get_read_len($ctx) !== $compressed
                    || inflate_get_status($ctx) !== ($compressed === $st['size'] ? ZLIB_STREAM_END : ZLIB_OK)) {
                    throw new UnexpectedValueException('Truncated, concatenated or damaged gzip stream.');
                }
                $next = $decoded + strlen($out);
                hash_update($hash, $out);
                hash_update($crc, $out);
                if ($decoded < strlen($header)) {
                    $prefix .= substr($out, 0, min($next, strlen($header)) - $decoded);
                }
                $start = max($decoded, strlen($header));
                $end = min($next, $payloadEnd);
                if ($end > $start) {
                    $payload .= substr($out, $start - $decoded, $end - $start);
                }
                if ($next > $payloadEnd) {
                    $suffix .= substr($out, max(0, $payloadEnd - $decoded));
                }
                $decoded = $next;
            }
            $endStat = fstat($fp);
            clearstatcache(true, $path);
            $pathStat = lstat($path);
            if ($pathStat === false || $pathStat['ino'] !== $st['ino'] || $pathStat['dev'] !== $st['dev']
                || $prefix !== $header || $suffix !== $footer || $decoded !== $size || fread($fp, 1) !== ''
                || strlen($payload) !== $payloadEnd - strlen($header) || hash_final($crc) !== sprintf('%08x', $meta['crc'])
                || array_intersect_key($st, array_flip(['size','ino','dev','mtime','ctime','nlink'])) !==
                   array_intersect_key($endStat, array_flip(['size','ino','dev','mtime','ctime','nlink']))) {
                throw new UnexpectedValueException('PCOV ownership, framing or end checks failed.');
            }
            $receipt = getenv('STDNUM_MUTATION_COVERAGE_RECEIPTS');
            if (!is_string($receipt) || $receipt !== realpath($receipt) || !is_dir($receipt)
                || basename($receipt) !== 'coverage-receipts' || basename(dirname($receipt)) !== 'mutation-resources') {
                throw new UnexpectedValueException('Unbound PCOV receipt directory.');
            }
            $target = $receipt.'/'.basename($path).'.json';
            $proof = json_encode(['source' => basename($path), 'expanded_bytes' => $size,
                'expanded_sha256' => hash_final($hash), 'compressed_bytes' => $compressed,
                'compressed_sha256' => hash_final($compressedHash), 'crc32' => sprintf('%08x', $meta['crc'])], JSON_THROW_ON_ERROR)."\n";
            $stream = fopen($target, 'xb');
            if ($stream === false || fwrite($stream, $proof) !== strlen($proof) || !fclose($stream)) {
                throw new UnexpectedValueException('Incomplete PCOV transport evidence.');
            }
            return $payload;
        } finally {
            fclose($fp);
        }
    }
}
