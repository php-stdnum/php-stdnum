<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum;

use Stdnum\Contract\InvalidReason;

/**
 * The library **declined to examine the input**, for a reason that is not a
 * property of any identifier.
 *
 * This is a deliberately separate type from {@see GenericInvalidReason}, and the
 * separation is the point. Every case of that enum is a claim *about the
 * identifier* — its format, its length, its check digit, its date, its component,
 * or (for `UnsupportedIdentifierClass`) which register issued it. A case here is
 * a claim about **the call**: nothing was decided about the value, because it was
 * never inspected. A consumer routes the two differently and can do so with a
 * single `instanceof`:
 *
 * ```php
 * $reason = Vat::check($input);
 * if ($reason instanceof InputRejection) {
 *     // We refused to look. Not "their VAT number is wrong."
 * }
 * ```
 *
 * The byte budget applies before normalization. Padding alone can exceed it.
 * check() identifies the refusal; isValid() returns false and tryParse() returns null.
 */
enum InputRejection: string implements InvalidReason
{
    /**
     * The raw input was longer than {@see \Stdnum\Support\InputBound::MAX_INPUT_LENGTH}
     * and was refused on an O(1) `strlen` before anything was derived from it.
     *
     * No identifier rule was consulted, and none is implied. The value may or may
     * not contain a well-formed number; this outcome does not say.
     */
    case TooLarge = 'input_too_large';
}
