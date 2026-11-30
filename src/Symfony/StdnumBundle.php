<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Symfony;

use Stdnum\Symfony\Doctrine\GuardConnectionFactoriesPass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Optional validation, Form, Serializer and Doctrine bundle. Register manually in config/bundles.php.
 * No distributed Symfony Flex recipe is supplied by this library.
 */
final class StdnumBundle extends Bundle
{
    public function build(#[\SensitiveParameter] ContainerBuilder $container): void
    {
        // Inspect the completed DBAL registrations after DoctrineBundle's configuration passes.
        $container->addCompilerPass(new GuardConnectionFactoriesPass(), PassConfig::TYPE_OPTIMIZE);
    }
}
