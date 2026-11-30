<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AF;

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
 * Afghan postcode. Structural validation and lexical generation (docs/reference/af.md#af-postcode-provenance).
 *
 * @link https://afghanpost.gov.af/en/postal-code
 */
#[NumberType(iso: Iso::AF, kind: Kind::PostalRouting, name: 'Afghan postcode', localName: 'Postcode', id: 'af.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        $digits = NumericPostalCode::digits($value, 6, InvalidPostcodeException::class);
        $province = substr($digits, 0, 2);
        if ($province < '10' || $province > '43' || substr($digits, 2, 2) === '00' || substr($digits, 4) === '00') {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidComponent, 'The Afghan postcode requires province 10–43, district 01–99 and delivery zone 01–99.');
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
        $rng = Fake::rng($seed);

        return new static(sprintf('%02d%02d%02d', $rng->nextInt(10, 43), $rng->nextInt(1, 99), $rng->nextInt(1, 99)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
