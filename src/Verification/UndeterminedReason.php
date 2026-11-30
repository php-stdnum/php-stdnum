<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Verification;

/**
 * Why an existence check came back {@see ExistenceStatus::Undetermined} — the
 * check did not fail to find the number, it failed to run to a conclusion.
 */
enum UndeterminedReason: string
{
    /** The service did not answer within the allotted time. */
    case Timeout = 'timeout';

    /** The caller (or the member state) is over its concurrent-request limit. */
    case RateLimited = 'rate_limited';

    /** The upstream / member-state service is down or refusing to answer. */
    case ServiceUnavailable = 'service_unavailable';

    /** The request never completed at the transport level (connection error). */
    case TransportError = 'transport_error';

    /** A response arrived but could not be parsed into a verdict. */
    case MalformedResponse = 'malformed_response';
}
