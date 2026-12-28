<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Integration;

use DateTimeImmutable;
use InvalidArgumentException;
use ReflectionMethod;
use ReflectionNamedType;
use Stdnum\Contract\BranchFaceted;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\InvalidNumberException;
use Stdnum\Registry\Registry;
use Stdnum\Support\Mask;
use Throwable;
use UnitEnum;

/**
 * Stateless, framework-free presentation for exact registered identifier objects.
 * Canonical text is the default. Masks and public registry metadata are selected by the caller.
 * Native masks remain personal-data presentation, not anonymity or authorization.
 *
 * @phpstan-import-type ManifestEntry from Registry
 */
final class IdentifierPresenter
{
    /**
     * @throws InvalidArgumentException for a representation that the type does not support.
     * @throws PresentationException for an object that is not a registered identifier or cannot be formatted.
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public function present(
        #[\SensitiveParameter] mixed $identifier,
        #[\SensitiveParameter] string|UnitEnum $representation = 'canonical',
    ): string {
        $entry = $this->entry($identifier);
        if (! $identifier instanceof Validator || ! $identifier instanceof Formattable) {
            throw new PresentationException('presentation_failed', $entry['id']);
        }
        if ($representation === 'canonical') {
            return $identifier->compact();
        }

        $method = new ReflectionMethod($entry['class'], 'format');
        $nativeType = ($method->getParameters()[0] ?? null)?->getType();
        if (! $nativeType instanceof ReflectionNamedType || ! enum_exists($nativeType->getName())) {
            throw new PresentationException('presentation_failed', $entry['id']);
        }
        $enum = $nativeType->getName();
        $selected = null;
        foreach ($enum::cases() as $case) {
            if (($representation instanceof UnitEnum && $representation === $case)
                || (is_string($representation) && $representation === strtolower($case->name))) {
                $selected = $case;
                break;
            }
        }
        if ($selected === null) {
            if ($representation === 'masked') {
                return Mask::window($identifier->compact());
            }
            throw new InvalidArgumentException('The requested identifier representation is not a supported native format.');
        }

        try {
            $formatter = $method->getClosure($identifier);
            $formatted = $formatter($selected);
        } catch (Throwable) {
            // Formatter failures may carry the input. No unsafe previous cause,
            // scalar conversion or raw representation is used as a fallback.
            throw new PresentationException('presentation_failed', $entry['id']);
        }
        if (! is_string($formatted)
            || ($selected->name === 'Masked' && (! str_contains($formatted, Mask::MASK_CHARACTER) || str_contains($formatted, $identifier->compact())))) {
            throw new PresentationException('presentation_failed', $entry['id']);
        }

        return $formatted;
    }

    /**
     * Apply the native display policy or an exact pattern to a registered identifier.
     *
     * @throws InvalidArgumentException for an invalid pattern or one that exposes the entire value.
     * @throws PresentationException for an unregistered identifier or a failed presentation.
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public function mask(#[\SensitiveParameter] mixed $identifier, #[\SensitiveParameter] ?string $pattern = null): string
    {
        return $pattern === null
            ? $this->present($identifier, 'masked')
            : Mask::apply($this->present($identifier), $pattern);
    }

    /**
     * Explicit null-aware field boundary; ordinary present() never guesses a type.
     *
     * @throws InvalidArgumentException for a representation that the type does not support.
     * @throws PresentationException for an object that is not a registered identifier or cannot be formatted.
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public function nullable(
        #[\SensitiveParameter] mixed $identifier,
        #[\SensitiveParameter] string|UnitEnum $representation = 'canonical',
    ): ?string {
        return $identifier === null ? null : $this->present($identifier, $representation);
    }

    /**
     * An explicit selector is mandatory when parsing text. Objects belong to present().
     *
     * @param array<array-key, mixed> $options Native parser options, validated by the codec.
     * @throws InvalidArgumentException for an unknown selector, a wrong parser option or an unsupported representation.
     * @throws PresentationException for a value that is not text, that the type refuses or that cannot be formatted.
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public function fromString(
        #[\SensitiveParameter] string $type,
        #[\SensitiveParameter] mixed $value,
        #[\SensitiveParameter] string|UnitEnum $representation = 'canonical',
        #[\SensitiveParameter] array $options = [],
        ?DateTimeImmutable $now = null,
    ): string {
        try {
            $codec = new IdentifierCodec($type, $options, $now);
        } catch (InvalidArgumentException) {
            // A malformed selector or option can itself contain application data;
            // discard its original trace as well as its message and previous cause.
            throw new InvalidArgumentException('Unknown identifier selector or invalid native parser configuration.');
        }
        if (! is_string($value)) {
            throw new PresentationException('invalid_type', $codec->id);
        }
        try {
            $identifier = $codec->parse($value);
        } catch (InvalidNumberException $exception) {
            throw new PresentationException(ReasonCode::for($exception->reason), $codec->id);
        } catch (InputTypeException $exception) {
            throw new PresentationException($exception->reason, $codec->id);
        }

        return $this->present($identifier, $representation);
    }

    /**
     * Only public type descriptions and branch-aware facets can be selected.
     * Never inspect arbitrary properties/getters or the type's rich export helpers.
     *
     * @param array<array-key, mixed> $fields
     * @return array<string, string|list<string>|null>
     * @throws InvalidArgumentException when the selection contains an unsupported field.
     * @throws PresentationException for an object that is not a registered identifier.
     * @throws \Stdnum\MissingResourceException when a bundled data file cannot be read.
     */
    public function metadata(#[\SensitiveParameter] mixed $identifier, #[\SensitiveParameter] array $fields = []): array
    {
        $entry = $this->entry($identifier);
        $allowed = ['type', 'iso', 'scheme', 'name', 'localName', 'abbreviation', 'kinds'];
        if (! array_is_list($fields)) {
            throw new InvalidArgumentException('Identifier metadata selection must be a list of supported public fields.');
        }
        $metadata = [];
        foreach ($fields as $field) {
            if (! is_string($field) || ! in_array($field, $allowed, true)) {
                throw new InvalidArgumentException('Identifier metadata selection contains an unsupported public field.');
            }
            if ($field === 'type') {
                $metadata[$field] = $entry['id'];
            } elseif ($field === 'scheme') {
                $metadata[$field] = $entry['scheme'] ?? null;
            } elseif ($field === 'kinds') {
                if ($identifier instanceof BranchFaceted) {
                    $facets = [];
                    foreach ($identifier->kinds() as $kind) {
                        $facets[] = $kind->value;
                    }
                    $metadata[$field] = $facets;
                } else {
                    $metadata[$field] = Registry::kindsOf($entry);
                }
            } else {
                $metadata[$field] = $entry[$field];
            }
        }

        return $metadata;
    }

    /** @return ManifestEntry */
    private function entry(#[\SensitiveParameter] mixed $identifier): array
    {
        if (is_object($identifier)) {
            try {
                return Registry::resolve($identifier::class);
            } catch (InvalidArgumentException) {
                // An unregistered object is refused like any other unsupported value.
            }
        }

        throw new PresentationException('invalid_type');
    }
}
