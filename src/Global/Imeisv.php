<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Algorithm\Luhn;
use Stdnum\Attribute\GlobalNumberType;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Global\Internal\ImeisvFaker;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Bare IMEISV: TAC8, SNR6, SVN2 and no checksum. Reserved SVN99 is retained.
 * [UNSOURCED:global-imeisv-allocation-unchecked] TAC/SNR/SVN assignment is unchecked.
 * Sources, rules and limitations: docs/reference/international.md#global-imeisv-provenance.
 *
 * @link https://www.etsi.org/deliver/etsi_ts/123000_123099/123003/19.08.00_60/ts_123003v190800p.pdf Clauses 6.2–6.4 and normative Annex B
 * @link https://imeidb.gsma.com/imei/resources/documents/TS.06%20v28.1%20IMEI%20Allocation%20and%20Approval%20Process.pdf Informative Annex C: ordinary SVN 00–98, reserved 99
 * @link https://www.rfc-editor.org/rfc/rfc7254.html Separate URN representation and privacy
 */
#[GlobalNumberType(kind: Kind::Object, name: 'International Mobile station Equipment Identity and Software Version Number', abbreviation: 'IMEISV', id: 'global.imeisv')]
final readonly class Imeisv implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = ImeisvFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidImeisvException::inputTooLarge($value);
            }
            $normalized = trim($value, " \t\n\r\v\f");
            if (preg_match('/\A[0-9]+\z/D', $normalized) !== 1) {
                throw InvalidImeisvException::invalidFormat($normalized);
            }
            if (strlen($normalized) !== 16) {
                throw InvalidImeisvException::invalidLength($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidImeisvException $exception) {
            throw $exception->forInput($value);
        }
    }

    public static function parse(#[\SensitiveParameter] string $value): self
    {
        return new self($value);
    }

    public static function tryParse(#[\SensitiveParameter] string $value): ?self
    {
        try {
            return new self($value);
        } catch (InvalidImeisvException) {
            return null;
        }
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return self::tryParse($value) !== null;
    }

    public static function check(#[\SensitiveParameter] string $value): ?InvalidReason
    {
        try {
            new self($value);

            return null;
        } catch (InvalidImeisvException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Field syntax has no checksum or allocation evidence. */
    public static function corroboration(): array
    {
        return [];
    }

    /** Decimal TAC/SNR and ordinary SVN 00..98 only; no allocation or clock read. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(ImeisvFaker::build(Fake::rng($seed)));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    /** The first eight positions; historical TAC/FAC partitions are not inferred. */
    public function getTypeAllocationCode(): string
    {
        return substr($this->value, 0, 8);
    }

    public function getSerialNumber(): string
    {
        return substr($this->value, 8, 6);
    }

    public function getSoftwareVersionNumber(): string
    {
        return substr($this->value, 14, 2);
    }

    /** Reserved status alone; no claim about ordinary-value issuance eligibility. */
    public function isSoftwareVersionReserved(): bool
    {
        return $this->getSoftwareVersionNumber() === '99';
    }

    /** Rebuild the checked display IMEI from the shared TAC/SNR, excluding SVN. */
    public function toImei(): Imei
    {
        $body = substr($this->value, 0, 14);

        return new Imei($body.Luhn::checkDigit($body));
    }

    public function format(#[\SensitiveParameter] ImeisvFormat $format = ImeisvFormat::Raw): string
    {
        return match ($format) {
            ImeisvFormat::Raw => $this->value,
            ImeisvFormat::Masked => Mask::window($this->value),
        };
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
