<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony\Serializer;

use Stdnum\Integration\ReasonCode;
use Stdnum\MissingResourceException;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @internal Serializer errors use the validators catalogue and its type/reason/fallback order. */
final class Messages
{
    public static function text(?string $type, string $reason, #[\SensitiveParameter] ?TranslatorInterface $translator = null): string
    {
        $token = ReasonCode::messageKey($reason);
        if ($translator !== null) {
            $keys = $type === null ? [] : ['stdnum.types.'.$type.'.'.$token];
            foreach ([...$keys, 'stdnum.'.$token, 'stdnum.invalid_identifier'] as $key) {
                $message = $translator->trans($key, [], 'validators');
                if ($message !== $key) {
                    return $message;
                }
            }
        }

        // Reading this small bundled catalogue needs neither the optional
        // Translation component nor an additional XML-extension requirement.
        $path = __DIR__.'/../translations/validators.en.xlf';
        if (! is_file($path) || ! is_readable($path)) {
            throw new MissingResourceException($path);
        }
        $catalogue = file_get_contents($path);
        if ($catalogue === false) {
            throw new MissingResourceException($path);
        }
        foreach ([$token, 'invalid_identifier'] as $key) {
            if (preg_match('/<trans-unit id="'.preg_quote($key, '/').'"[^>]*>\s*<source>.*?<\/source>\s*<target>(.*?)<\/target>/s', $catalogue, $match) === 1) {
                return html_entity_decode($match[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
        }

        throw new MissingResourceException($path);
    }
}
