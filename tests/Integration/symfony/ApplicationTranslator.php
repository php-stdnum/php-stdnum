<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Integration\SymfonyApplication;

use Symfony\Contracts\Translation\TranslatorInterface;

final class ApplicationTranslator implements TranslatorInterface
{
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        return 'Application validator.';
    }

    public function getLocale(): string
    {
        return 'en';
    }
}
