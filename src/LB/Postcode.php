<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LB;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\Internal\NumericPostalCode;
use Stdnum\Postal\PostalFormat;
use Stdnum\Postal\PostalValue;
use Stdnum\Support\Fake;
use Stringable;

/**
 * @see docs/reference/lb.md#lb-postcode-qualification
 *
 * @link https://www.libanpost.com/english/tools-support/contact-us
 */
#[NumberType(iso: Iso::LB, kind: Kind::PostalRouting, name: 'Lebanese postcode (September 2004 profile)', localName: 'Postcode', id: 'lb.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $width = strlen($value) === 4 ? 4 : 8;
        $this->value = NumericPostalCode::digits($value, $width, InvalidPostcodeException::class, split: 4, separator: ' ');
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        Fake::rng($seed);

        return new static('1000');
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        $split = strlen($this->value) === 8 ? 4 : null;

        return NumericPostalCode::format($this->value, $format, split: $split, separator: ' ');
    }
}
