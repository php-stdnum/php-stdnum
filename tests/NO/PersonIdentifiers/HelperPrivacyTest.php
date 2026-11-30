<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\NO\Internal\PersonalNumberChecksum;
use Stdnum\NO\Internal\PersonalNumberComponents;

it('protects every Norwegian internal identifier or identifier-part parameter from captured trace arguments', function (): void {
    foreach ([[PersonalNumberChecksum::class, 'firstControls'], [PersonalNumberChecksum::class, 'secondControl'], [PersonalNumberChecksum::class, 'isValid'], [PersonalNumberComponents::class, 'isValid']] as [$class, $method]) {
        $parameter = (new ReflectionMethod($class, $method))->getParameters()[0];
        expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
});
