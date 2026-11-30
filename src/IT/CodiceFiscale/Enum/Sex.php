<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT\CodiceFiscale\Enum;

/**
 * Sex encoded in a Codice Fiscale: the day field is 01–31 for males and 41–71
 * (day + 40) for females.
 */
enum Sex: string
{
    case Male = 'M';
    case Female = 'F';
}
