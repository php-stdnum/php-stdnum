<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AR;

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

/** @see docs/reference/ar.md#ar-cpa-provenance */
#[NumberType(iso: Iso::AR, kind: Kind::PostalRouting, name: 'Argentine postal code', localName: 'Código Postal Argentino', abbreviation: 'CPA', id: 'ar.cpa')]
final readonly class Cpa implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    private const PROVINCES = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidCpaException::inputTooLarge($value);
        }
        $upper = strtoupper($value);
        if (preg_match('/\A[A-Z0-9]+\z/D', $upper) !== 1) {
            throw new InvalidCpaException($value, GenericInvalidReason::InvalidFormat, 'Argentine CPA requires an ASCII letter, four digits and three letters.');
        }
        if (strlen($upper) !== 8) {
            throw new InvalidCpaException($value, GenericInvalidReason::InvalidLength, 'Argentine CPA requires eight characters.');
        }
        if (preg_match('/\A[A-Z][0-9]{4}[A-Z]{3}\z/D', $upper) !== 1) {
            throw new InvalidCpaException($value, GenericInvalidReason::InvalidFormat, 'Argentine CPA requires an ASCII letter, four digits and three letters.');
        }
        if (! str_contains(self::PROVINCES, $upper[0])) {
            throw new InvalidCpaException($value, GenericInvalidReason::InvalidComponent, 'Argentine CPA requires a postal province letter.');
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
        $rng = Fake::rng($seed);
        $value = self::PROVINCES[$rng->nextInt(0, strlen(self::PROVINCES) - 1)].$rng->nextInt(1000, 9999);
        for ($i = 0; $i < 3; $i++) {
            $value .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'[$rng->nextInt(0, 25)];
        }

        return new static($value);
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return NumericPostalCode::format($this->value, $format);
    }
}
