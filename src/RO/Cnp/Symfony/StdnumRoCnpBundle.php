<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Symfony;

use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Symfony bundle entry point. The container extension is resolved via the
 * framework convention `DependencyInjection\StdnumRoCnpExtension`.
 *
 * No Flex recipe ships for this package, so register the bundle manually in
 * `config/bundles.php`:
 *
 *   Stdnum\RO\Cnp\Symfony\StdnumRoCnpBundle::class => ['all' => true],
 */
final class StdnumRoCnpBundle extends Bundle
{
}
