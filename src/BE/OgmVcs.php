<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BE;

use DateTimeImmutable;
use JsonSerializable;
use Stdnum\Attribute\NumberType;
use Stdnum\BE\Internal\OgmVcsCheck;
use Stdnum\BE\Internal\OgmVcsFaker;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\InvalidReason;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Support\Fake;
use Stdnum\Support\InputBound;
use Stdnum\Support\Mask;
use Stdnum\Support\MasksIdentifier;
use Stdnum\Support\SerializesIdentifier;
use Stringable;

/**
 * Belgian OGM/VCS structured communication, preserving all twelve digits.
 * Local syntax and control only; no invoice, assignment or payment lookup.
 * Sources, rules and limitations: docs/reference/be.md#be-ogm-vcs-provenance.
 *
 * @link https://febelfin.be/en/themes/digitalization-innovation/regulations/conditions-for-offering-credit-transfers
 * @link https://febelfin.be/media/pages/publicaties/2023/febelfin-standaarden-voor-online-bankieren/9be9548257-1738925080/febelfin-aos-ogmvcs_0.pdf
 */
#[NumberType(iso: Iso::BE, kind: Kind::Bank, name: 'OGM/VCS', localName: 'Gestructureerde mededeling / Communication structuree', abbreviation: 'OGM/VCS', id: 'be.ogm_vcs')]
final readonly class OgmVcs implements Detectable, Fakeable, SemanticExtractor, Formattable, JsonSerializable, Stringable
{
    use MasksIdentifier;
    use SerializesIdentifier;

    private const MASK_FORMAT = OgmVcsFormat::class;

    public string $value;

    public function __construct(#[\SensitiveParameter] string $value)
    {
        try {
            if (InputBound::exceeds($value)) {
                throw InvalidOgmVcsException::inputTooLarge($value);
            }
            $normalized = trim($value, " \t\n\r\v\f");
            if (preg_match('/\A[0-9]+\z/D', $normalized) !== 1) {
                if (preg_match('/\A\+\+\+[0-9]{3}\/[0-9]{4}\/[0-9]{5}\+\+\+\z/D', $normalized) !== 1) {
                    throw InvalidOgmVcsException::invalidFormat($normalized);
                }
                $normalized = str_replace(['+', '/'], '', $normalized);
            }
            if (strlen($normalized) !== 12) {
                throw InvalidOgmVcsException::invalidLength($normalized);
            }
            if (OgmVcsCheck::digits(substr($normalized, 0, 10)) !== substr($normalized, 10)) {
                throw InvalidOgmVcsException::invalidChecksum($normalized);
            }
            $this->value = $normalized;
        } catch (InvalidOgmVcsException $exception) {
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
        } catch (InvalidOgmVcsException) {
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
        } catch (InvalidOgmVcsException $exception) {
            return $exception->reason;
        }
    }

    /** @return list<Corroboration> Local control evidence, without creditor or invoice attribution. */
    public static function corroboration(): array
    {
        return [Corroboration::Checksum];
    }

    /** Synthetic local structure and control only; now is ignored without inspection. */
    public static function fake(
        #[\SensitiveParameter] ?int $seed = null,
        #[\SensitiveParameter] ?DateTimeImmutable $now = null,
    ): static {
        return new static(OgmVcsFaker::build(Fake::rng($seed)));
    }

    public function getReference(): string
    {
        return substr($this->value, 0, 10);
    }

    public function getCheckDigits(): string
    {
        return substr($this->value, 10);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function compact(): string
    {
        return $this->value;
    }

    public function format(#[\SensitiveParameter] OgmVcsFormat $format = OgmVcsFormat::Raw): string
    {
        return match ($format) {
            OgmVcsFormat::Raw => $this->value,
            OgmVcsFormat::Masked => Mask::window($this->value),
            OgmVcsFormat::Separated => '+++'.substr($this->value, 0, 3).'/'.substr($this->value, 3, 4).'/'.substr($this->value, 7).'+++',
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
