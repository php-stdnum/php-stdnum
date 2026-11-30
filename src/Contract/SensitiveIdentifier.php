<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

/**
 * Library-owned exception properties redact the original input for this type.
 * Display, editing, serialization and database conversion use the ordinary value contract.
 */
interface SensitiveIdentifier extends Validator
{
}
