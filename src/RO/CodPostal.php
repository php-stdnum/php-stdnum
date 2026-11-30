<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Postal\Internal\NumericPostalCode;
use Stdnum\Postal\PostalFormat;
use Stdnum\Postal\PostalValue;
use Stdnum\Support\Fake;
use Stringable;

/** @see docs/reference/ro.md#ro-cod-postal-provenance */
#[NumberType(iso: Iso::RO, kind: Kind::PostalRouting, name: 'Romanian postal code', localName: 'Cod poștal')]
final readonly class CodPostal implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, width: 6, exception: InvalidCodPostalException::class);
        // Bucharest uses a four-digit street suffix. Elsewhere the third digit marks the locality class.
        if (preg_match('/\A(?:0[1-6][0-9]{4}|[0-9][0-8](?:[0-47][0-9]{3}|[56][1-9][0-9]{2}))\z/D', $digits) !== 1) {
            throw new InvalidCodPostalException($value, GenericInvalidReason::InvalidComponent, 'The Romanian postal region, district and locality positions must fit the postal coding scheme.');
        }
        $this->value = $digits;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(sprintf('06%04d', Fake::rng($seed)->nextInt(0, 9999)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
