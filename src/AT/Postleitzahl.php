<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AT;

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

/**
 * Four ASCII digits beginning with a routing zone in 1–9.
 * See docs/reference/at.md#at-postleitzahl-provenance.
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/autEn.pdf
 */
#[NumberType(iso: Iso::AT, kind: Kind::PostalRouting, name: 'Austrian postal code', localName: 'Postleitzahl', abbreviation: 'PLZ', id: 'at.postleitzahl')]
final readonly class Postleitzahl implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, width: 4, exception: InvalidPostleitzahlException::class);
        if ($digits[0] === '0') {
            throw new InvalidPostleitzahlException($value, GenericInvalidReason::InvalidComponent, 'The Austrian postal routing zone must be in 1–9.');
        }
        $this->value = $digits;
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static((string) Fake::rng($seed)->nextInt(1000, 9999));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
