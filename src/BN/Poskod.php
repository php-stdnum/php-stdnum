<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BN;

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

/** @see docs/reference/bn.md#bn-poskod-provenance */
#[NumberType(iso: Iso::BN, kind: Kind::PostalRouting, name: 'Brunei postcode', localName: 'Poskod', id: 'bn.poskod')]
final readonly class Poskod implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPoskodException::inputTooLarge($value);
        }
        $upper = strtoupper($value);
        if (preg_match('/\A[A-Z]{2}[0-9]+\z/D', $upper) !== 1) {
            throw new InvalidPoskodException($value, GenericInvalidReason::InvalidFormat, 'Brunei postcodes require two ASCII letters followed by four digits.');
        }
        if (strlen($upper) !== 6) {
            throw new InvalidPoskodException($value, GenericInvalidReason::InvalidLength, 'Brunei postcodes require six characters.');
        }
        if (! str_contains('BKPT', $upper[0])) {
            throw new InvalidPoskodException($value, GenericInvalidReason::InvalidComponent, 'Brunei postcode districts are B, K, P or T.');
        }
        $this->value = $upper;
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
        return new static(sprintf('BR%02d26', Fake::rng($seed)->nextInt(0, 99)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
