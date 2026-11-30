<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MW;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\Contract\Corroboration;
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
 * Malawian postcode. Structural validation and lexical generation (docs/reference/mw.md#mw-postcode-provenance).
 *
 * @link https://macra.mw/post-codes/
 */
#[NumberType(iso: Iso::MW, kind: Kind::PostalRouting, name: 'Malawian postcode', localName: 'Postcode', id: 'mw.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 6, InvalidPostcodeException::class);
        if ($digits[0] < '1' || $digits[0] > '3') {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidComponent, 'Malawian postcode regions range from 1 to 3.');
        }
        $this->value = $digits;
    }

    /** @return list<Corroboration> */
    public static function corroboration(): array
    {
        return [Corroboration::RegionTable];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static((string) Fake::rng($seed)->nextInt(101_100, 101_109));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
