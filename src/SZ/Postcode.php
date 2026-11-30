<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SZ;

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

/**
 * @see docs/reference/sz.md#sz-postcode-provenance
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/swzEn.pdf
 */
#[NumberType(iso: Iso::SZ, kind: Kind::PostalRouting, name: 'Eswatini postcode', localName: 'Post Code', id: 'sz.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostcodeException::inputTooLarge($value);
        }
        $upper = strtoupper($value);
        if (preg_match('/\A([A-Z])([0-9]+)\z/D', $upper, $parts) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, 'A regional letter must precede the office digits.');
        }
        $compact = $parts[1].$parts[2];
        if (strlen($compact) !== 4) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidLength, 'The postal code requires 4 characters.');
        }
        if (! str_contains('HLMS', $compact[0])) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidComponent, 'The postal region must be H, L, M or S.');
        }
        $this->value = $compact;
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
        return new static(sprintf('H%03d', Fake::rng($seed)->nextInt(100, 125)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
