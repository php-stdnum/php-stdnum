<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FO;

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
use Stdnum\Support\InputBound;
use Stringable;

/**
 * Faroese postcode (docs/reference/fo.md#fo-postnummar-provenance). Posta uses three digits domestically and FO-NNN on inbound mail.
 *
 * @link https://www.upu.int/UPU/media/upu/PostalEntitiesFiles/addressingUnit/FROEn.pdf
 */
#[NumberType(iso: Iso::FO, kind: Kind::PostalRouting, name: 'Faroese postcode', localName: 'Postnummar', id: 'fo.postnummar')]
final readonly class Postnummar implements Detectable, Fakeable, Formattable, JsonSerializable, Stringable
{
    use PostalValue;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        if (InputBound::exceeds($value)) {
            throw InvalidPostnummarException::inputTooLarge($value);
        }
        if (preg_match('/\A(?:FO-)?([0-9]+)\z/iD', $value, $matches) !== 1) {
            throw new InvalidPostnummarException($value, GenericInvalidReason::InvalidFormat, 'The Faroese postcode requires ASCII digits, optionally preceded by FO-.');
        }
        if (strlen($matches[1]) !== 3) {
            throw new InvalidPostnummarException($value, GenericInvalidReason::InvalidLength, 'The Faroese postcode requires three digits.');
        }
        $this->value = $matches[1];
    }

    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static((string) Fake::rng($seed)->nextInt(100, 999));
    }

    public function format(#[\SensitiveParameter] PostalFormat $format = PostalFormat::Raw): string
    {
        return $format === PostalFormat::Separated ? 'FO-'.$this->value : NumericPostalCode::format($this->value, $format);
    }
}
