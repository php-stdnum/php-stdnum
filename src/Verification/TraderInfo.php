<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Verification;

/**
 * Optional registration details an existence service may return alongside an
 * {@see ExistenceStatus::Exists} verdict (e.g. VIES trader name/address). Each
 * field is null when the service masks or omits it.
 */
final readonly class TraderInfo
{
    public function __construct(
        public ?string $name = null,
        public ?string $address = null,
    ) {
    }
}
