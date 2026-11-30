<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Vies\Support;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * A PSR-18 client test double: it returns (or throws) queued responses in order,
 * recording every request and the call count. Zero real network. A second call
 * with an exhausted queue throws — so a test proving "served from cache" simply
 * queues one response and asserts no second call was made.
 */
final class QueueHttpClient implements ClientInterface
{
    /** @var list<ResponseInterface|ClientExceptionInterface> */
    private array $queue;

    public int $calls = 0;

    /** @var list<RequestInterface> */
    public array $requests = [];

    public function __construct(ResponseInterface|ClientExceptionInterface ...$responses)
    {
        $this->queue = array_values($responses);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->calls++;
        $this->requests[] = $request;

        $next = array_shift($this->queue);
        if ($next === null) {
            throw new RuntimeException('QueueHttpClient: unexpected request to '.$request->getUri());
        }
        if ($next instanceof ClientExceptionInterface) {
            throw $next;
        }

        return $next;
    }
}
