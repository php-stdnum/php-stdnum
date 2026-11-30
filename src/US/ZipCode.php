<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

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

/** @see docs/reference/us.md#us-zip-code-provenance */
#[NumberType(iso: Iso::US, kind: Kind::PostalRouting, name: 'United States ZIP Code', localName: 'ZIP Code')]
final readonly class ZipCode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $this->value = strlen($value) === 5
            ? NumericPostalCode::digits($value, width: 5, exception: InvalidZipCodeException::class)
            : NumericPostalCode::digits($value, width: 9, exception: InvalidZipCodeException::class, split: 5);
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        $rng = Fake::rng($seed);
        $extended = $rng->nextInt(0, 1) === 1;
        $base = sprintf('%05d', $rng->nextInt(0, 99999));

        return new static($extended ? $base.sprintf('%04d', $rng->nextInt(0, 9999)) : $base);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, split: strlen($this->value) === 9 ? 5 : null);
    }
}
