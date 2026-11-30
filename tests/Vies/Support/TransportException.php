<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Vies\Support;

use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;

/**
 * A PSR-18 transport failure (the client could not complete the request).
 */
final class TransportException extends RuntimeException implements ClientExceptionInterface
{
}
