<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\KY;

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
 * @see docs/reference/ky.md#ky-postcode-provenance
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/cymEn.pdf
 */
#[NumberType(iso: Iso::KY, kind: Kind::PostalRouting, name: 'Cayman Islands postcode', localName: 'Postcode', id: 'ky.postcode')]
final readonly class Postcode implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostcodeException::inputTooLarge($value);
        }
        $upper = strtoupper($value);
        if (preg_match('/\A(KY[0-9])-?([0-9]+)\z/D', $upper, $parts) !== 1) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidFormat, 'Use KY followed by the island digit and section digits.');
        }
        $compact = $parts[1].$parts[2];
        if (strlen($compact) !== 7) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidLength, 'The postal code requires 7 characters.');
        }
        if (! str_contains('123', $compact[2])) {
            throw new InvalidPostcodeException($value, GenericInvalidReason::InvalidComponent, 'The island code must be 1, 2 or 3.');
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
        return new static(sprintf('KY111%02d', Fake::rng($seed)->nextInt(0, 99)));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format, split: 3);
    }
}
