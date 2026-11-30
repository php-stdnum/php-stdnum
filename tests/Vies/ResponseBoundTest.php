<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Stdnum\Tests\Vies\Support\InMemoryCache;
use Stdnum\Tests\Vies\Support\QueueHttpClient;
use Stdnum\Verification\ExistenceVerifiable;
use Stdnum\Verification\UndeterminedReason;
use Stdnum\Vies\Vies;

/*
 * The response-body bound. Vies::lookup() materialised the WHOLE PSR-7
 * response body with `(string) $response->getBody()` and then built a second,
 * larger structure on top of it with `json_decode` — neither bounded. A hostile
 * or malfunctioning upstream (or an MITM on a misconfigured client) sized that
 * allocation. A completed VIES verdict is a few hundred bytes of JSON; the body
 * is now read only up to Vies::MAX_RESPONSE_BYTES (64 KiB), and an over-limit body
 * is a malformed response — undetermined (retryable), never notExists.
 *
 * Revert-proof: restore `self::interpret((string) $response->getBody())` → the
 * 10 MB body is materialised → the memory assertions below go RED.
 *
 * Self-contained (like GeneralizationTest): its own uniquely-named helpers over
 * the autoloaded Support classes, so it does not depend on ViesTest's globals.
 */

function boundResponse(int $status, string $body): ResponseInterface
{
    $factory = new Psr17Factory();

    return $factory->createResponse($status)->withBody($factory->createStream($body));
}

function boundBody(bool $isValid, string $userError = ''): string
{
    return (string) json_encode(['isValid' => $isValid, 'userError' => $userError, 'name' => '---', 'address' => '---']);
}

function boundVerifier(QueueHttpClient $client): Vies
{
    return new Vies($client, new Psr17Factory(), new InMemoryCache(), 'test-cache-key-secret', 3600);
}

function boundSubject(): ExistenceVerifiable
{
    return new class () implements ExistenceVerifiable {
        public function existenceCountryCode(): string
        {
            return 'IT';
        }

        public function existenceNationalNumber(): string
        {
            return '70000000011';
        }
    };
}

it('returns a transport error when accessing the response body fails', function (): void {
    $response = $this->createStub(ResponseInterface::class);
    $response->method('getStatusCode')->willReturn(200);
    $response->method('getBody')->willThrowException(new RuntimeException('Simulated body access failure.'));

    $result = boundVerifier(new QueueHttpClient($response))->verify(boundSubject());

    expect($result->isUndetermined())->toBeTrue()
        ->and($result->reason)->toBe(UndeterminedReason::TransportError)
        ->and($result->trader)->toBeNull();
});

it('reads a seekable response from the beginning after middleware consumed it', function (): void {
    $response = boundResponse(200, boundBody(true, 'VALID'));
    $body = $response->getBody();
    $body->getContents();

    expect($body->tell())->toBe($body->getSize())
        ->and(boundVerifier(new QueueHttpClient($response))->verify(boundSubject())->isExists())->toBeTrue();
});

it('classifies a failed response rewind as a transport error', function (): void {
    $body = $this->createMock(StreamInterface::class);
    $body->method('isSeekable')->willReturn(true);
    $body->expects($this->once())->method('rewind')->willThrowException(new RuntimeException('Stream rewind failed.'));
    $body->expects($this->never())->method('read');
    $response = boundResponse(200, '')->withBody($body);

    expect(boundVerifier(new QueueHttpClient($response))->verify(boundSubject())->reason)
        ->toBe(UndeterminedReason::TransportError);
});

it('returns a retryable transport error when the stream fails after a valid-looking chunk', function (): void {
    $stream = $this->createStub(StreamInterface::class);
    $stream->method('getSize')->willReturn(null);
    $stream->method('eof')->willReturn(false);
    $served = false;
    $stream->method('read')->willReturnCallback(static function () use (&$served): string {
        if ($served) {
            throw new RuntimeException('Simulated read timeout.');
        }

        $served = true;

        return boundBody(true, 'VALID');
    });
    $client = new QueueHttpClient(
        boundResponse(200, '')->withBody($stream),
        boundResponse(200, boundBody(true, 'VALID')),
    );
    $verifier = boundVerifier($client);
    $subject = boundSubject();

    $result = $verifier->verify($subject);

    expect($result->isUndetermined())->toBeTrue()
        ->and($result->reason)->toBe(UndeterminedReason::TransportError)
        ->and($result->trader)->toBeNull()
        ->and($verifier->verify($subject)->isExists())->toBeTrue()
        ->and($client->calls)->toBe(2);
});

it('requires a complete response before accepting a valid-looking prefix', function (): void {
    $body = $this->createStub(StreamInterface::class);
    $body->method('getSize')->willReturn(null);
    $body->method('eof')->willReturn(false);
    // A nonblocking body can run out of available bytes before the message ends.
    $body->method('read')->willReturn(boundBody(true, 'VALID'), '');
    $response = boundResponse(200, '')->withBody($body);
    $result = boundVerifier(new QueueHttpClient($response))->verify(boundSubject());

    expect($result->reason)->toBe(UndeterminedReason::MalformedResponse);
});

it('declines an advertised over-limit response before reading any bytes', function (): void {
    $body = $this->createMock(StreamInterface::class);
    $body->method('getSize')->willReturn(65537);
    $body->expects($this->never())->method('read');
    $response = boundResponse(200, '')->withBody($body);

    expect(boundVerifier(new QueueHttpClient($response))->verify(boundSubject())->reason)
        ->toBe(UndeterminedReason::MalformedResponse);
});

it('accepts a complete 64 KiB verdict from a known-size stream', function (): void {
    $json = boundBody(true, 'VALID');
    $body = str_pad($json, 65536, ' ');
    $response = boundResponse(200, $body);

    expect(boundVerifier(new QueueHttpClient($response))->verify(boundSubject())->isExists())->toBeTrue();
});

it('accepts exactly 64 KiB when a stream signals EOF in its final nonempty read', function (): void {
    $stream = (new Psr17Factory())->createStream(str_pad(boundBody(true, 'VALID'), 65536, ' '));
    $body = $this->createMock(StreamInterface::class);
    $body->method('isSeekable')->willReturn(false);
    $body->expects($this->never())->method('rewind');
    $body->method('getSize')->willReturn(null);
    $body->method('eof')->willReturnCallback(fn (): bool => $stream->tell() === 65536);
    $body->method('read')->willReturnCallback($stream->read(...));
    $response = boundResponse(200, '')->withBody($body);

    expect(boundVerifier(new QueueHttpClient($response))->verify(boundSubject())->isExists())->toBeTrue();
});

it('checks for excess bytes following a valid 64 KiB prefix of an unknown-size response', function (): void {
    $stream = (new Psr17Factory())->createStream(str_pad(boundBody(true, 'VALID'), 65536, ' ').' ');
    $body = $this->createStub(StreamInterface::class);
    $body->method('getSize')->willReturn(null);
    $body->method('eof')->willReturnCallback($stream->eof(...));
    $body->method('read')->willReturnCallback($stream->read(...));
    $response = boundResponse(200, '')->withBody($body);

    expect(boundVerifier(new QueueHttpClient($response))->verify(boundSubject())->reason)
        ->toBe(UndeterminedReason::MalformedResponse);
});

it('an over-limit response body is bounded to undetermined, not materialised', function (): void {
    // A 10 MB body with a known size: the bound rejects it on the advertised size,
    // before reading a byte.
    $huge = str_repeat('7', 10_000_000);
    $vies = boundVerifier(new QueueHttpClient(boundResponse(200, $huge)));

    // Warm up so first-call autoload/JIT noise is excluded from the delta.
    boundVerifier(new QueueHttpClient(boundResponse(200, boundBody(true, 'VALID'))))->verify(boundSubject());

    memory_reset_peak_usage();
    $before = memory_get_peak_usage();
    $result = $vies->verify(boundSubject());
    $delta = memory_get_peak_usage() - $before;

    expect($result->isUndetermined())->toBeTrue()
        ->and($result->reason)->toBe(UndeterminedReason::MalformedResponse)
        ->and($result->isNotExists())->toBeFalse()
        // The whole point: the 10 MB body is NOT copied into a PHP string, let alone
        // decoded on top of it. Pre-fix this allocated ~2x the body.
        ->and($delta)->toBeLessThan(1_048_576, sprintf('over-limit body materialised %d bytes', $delta));
});

it('a large body just under the limit is still read and interpreted (no false reject)', function (): void {
    // Pad a genuine positive verdict with whitespace to ~60 KiB — under the 64 KiB
    // bound — and confirm it is parsed normally, so the bound cannot refuse a real
    // (even verbose) response.
    $padded = str_repeat(' ', 60_000).boundBody(true, 'VALID');   // leading whitespace is JSON-insignificant
    expect(strlen($padded))->toBeLessThan(65536);

    $result = boundVerifier(new QueueHttpClient(boundResponse(200, $padded)))->verify(boundSubject());

    expect($result->isExists())->toBeTrue()
        ->and($result->isUndetermined())->toBeFalse();
});

it('an unknown-size streaming body is read in bounded chunks and cannot exhaust memory', function (): void {
    // The defence-in-depth path: a body that omits its size (getSize()===null) and
    // would stream far past the cap. readBounded() stops at the cap regardless.
    $streamingHuge = new class () implements StreamInterface {
        private int $served = 0;

        private const TOTAL = 5_000_000; // 5 MB, well over the 64 KiB cap

        public function read(int $length): string
        {
            $n = max(0, min($length, self::TOTAL - $this->served));
            $this->served += $n;

            return str_repeat('7', $n);
        }

        public function eof(): bool
        {
            return $this->served >= self::TOTAL;
        }

        public function getSize(): ?int
        {
            return null; // size unknown — forces the chunked path
        }

        public function __toString(): string
        {
            return '';
        }

        public function close(): void
        {
        }

        public function detach()
        {
            return null;
        }

        public function tell(): int
        {
            return $this->served;
        }

        public function isSeekable(): bool
        {
            return false;
        }

        public function seek(int $offset, int $whence = SEEK_SET): void
        {
        }

        public function rewind(): void
        {
        }

        public function isWritable(): bool
        {
            return false;
        }

        public function write(string $string): int
        {
            return 0;
        }

        public function isReadable(): bool
        {
            return true;
        }

        public function getContents(): string
        {
            return '';
        }

        public function getMetadata(?string $key = null): mixed
        {
            return null;
        }
    };

    $client = new QueueHttpClient(boundResponse(200, '')->withBody($streamingHuge));

    memory_reset_peak_usage();
    $before = memory_get_peak_usage();
    $result = boundVerifier($client)->verify(boundSubject());
    $delta = memory_get_peak_usage() - $before;

    expect($result->isUndetermined())->toBeTrue()
        ->and($result->reason)->toBe(UndeterminedReason::MalformedResponse)
        ->and($delta)->toBeLessThan(1_048_576, sprintf('streaming body read %d bytes past the cap', $delta));
});
