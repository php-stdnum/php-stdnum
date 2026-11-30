<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BH;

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
use Stdnum\Support\InputBound;
use Stringable;

/** @see docs/reference/bh.md#bh-postcode-provenance */
#[NumberType(iso: Iso::BH, kind: Kind::PostalRouting, name: 'Bahraini postcode', localName: 'Postcode', id: 'bh.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostcodeException::inputTooLarge($value);
        }
        if (preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, 'Bahraini postcodes require ASCII digits.');
        }
        $length = strlen($value);
        if ($length !== 3 && $length !== 4) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidLength, 'Bahraini postcodes require three or four digits.');
        }
        if ($value[0] === '0' || (int) $value > 1_299) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidComponent, 'Bahraini postcodes require an unpadded region from 1 through 12.');
        }
        $this->value = $value;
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
        return new static((string) Fake::rng($seed)->nextInt(100, 1_299));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
